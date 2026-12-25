<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\AccountStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PrestasiInvitationRequest;
use App\Models\AdmissionPeriod;
use App\Models\PrestasiInvitation;
use App\Models\PrestasiInvitationBatch;
use App\Services\Authentication\PrestasiInvitationService;
use App\Support\PtspQrCodeGenerator;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Date;
use Illuminate\View\View;

/**
 * Superadmin-only management of private Prestasi invitation batches.
 *
 * Security (P06 plan): plaintext codes exist only in the create-response
 * snapshot, the one-time reveal view and the batch PDF. They are never
 * logged, flashed, stored in sessions/old input, or exposed in URLs.
 */
class PrestasiInvitationController extends Controller
{
    public function __construct(private readonly PrestasiInvitationService $invitations) {}

    /**
     * Enforce exact single-role superadmin on a fresh user, mirroring the
     * annual configuration editor (authorization is never cached).
     */
    private function ensureSuperadmin(Request $request): void
    {
        $user = $request->user()?->fresh();

        abort_unless(
            $user !== null
            && $user->isAdmin() && $user->account_status === AccountStatus::ACTIVE
            && $user->hasRole('superadmin')
            && $user->getRoleNames()->all() === ['superadmin'],
            403,
        );
    }

    public function index(Request $request): Response
    {
        $this->ensureSuperadmin($request);

        return response()->view('admin.prestasi-invitations.index', $this->indexData())->header('Cache-Control', 'no-store, max-age=0')->header('Referrer-Policy', 'no-referrer');
    }

    /** @return array{periods: Collection<int, AdmissionPeriod>, quotas: array<int, int>, batches: Collection<int, PrestasiInvitationBatch>} */
    private function indexData(): array
    {
        $periods = AdmissionPeriod::query()->orderByDesc('start_date')->get()
            ->filter(fn (AdmissionPeriod $period): bool => $this->invitations->canIssueForPeriod($period));

        return [
            'periods' => $periods,
            'quotas' => $periods->mapWithKeys(fn (AdmissionPeriod $period): array => [$period->id => $this->invitations->quotaUsed($period)])->all(),
            'batches' => PrestasiInvitationBatch::query()->with(['invitations', 'admissionPeriod'])->orderByDesc('id')->get(),
        ];
    }

    public function store(PrestasiInvitationRequest $request): Response
    {
        $this->ensureSuperadmin($request);

        /** @var AdmissionPeriod $period */
        $period = AdmissionPeriod::query()->findOrFail($request->integer('admission_period_id'));

        $validated = $request->validated();

        $generated = $this->invitations->generateBatch(
            issuer: $request->user(),
            period: $period,
            issuerSource: (string) $validated['issuer_source'],
            issuerName: (string) $validated['issuer_name'],
            count: (int) $validated['count'],
            expiresAt: Date::parse($validated['expires_at']),
        );

        $this->invitations->audit('prestasi_invitation_batch_created', $generated['batch'], $request->user(), [
            'issuer_source' => $validated['issuer_source'],
            'token_count' => count($generated['codes']),
            'admission_period_id' => $period->id,
        ]);

        // The codes are shown once in this response snapshot only. The page is
        // no-store so nothing lingers in browser cache or back-button state.
        return response()
            ->view('admin.prestasi-invitations.index', $this->indexData() + [
                'issuedCodes' => $generated['codes'],
                'issuedBatch' => $generated['batch'],
            ], 200, [
                'Cache-Control' => 'no-store, max-age=0',
                'Referrer-Policy' => 'no-referrer',
            ]);
    }

    /**
     * One-time authorized reveal of a single invitation code.
     */
    public function reveal(Request $request, PrestasiInvitation $invitation): Response
    {
        $this->ensureSuperadmin($request);

        abort_unless($invitation->isUsable(), 404, 'Undangan tidak aktif.');

        $code = $this->invitations->reveal($invitation);

        $this->invitations->audit('prestasi_invitation_revealed', $invitation, $request->user(), [
            'batch_id' => $invitation->batch_id,
            'status' => $invitation->status,
        ]);

        return response()
            ->view('admin.prestasi-invitations.reveal', [
                'invitation' => $invitation,
                'code' => $code,
            ])
            ->header('Cache-Control', 'no-store, max-age=0')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function revoke(Request $request, PrestasiInvitation $invitation): RedirectResponse
    {
        $this->ensureSuperadmin($request);

        $revoked = $this->invitations->revoke($invitation, $request->user());

        if ($revoked) {
            $this->invitations->audit('prestasi_invitation_revoked', $invitation, $request->user(), [
                'batch_id' => $invitation->batch_id,
            ]);
        }

        return redirect()
            ->route('admin.prestasi-invitations.index')
            ->with('success', $revoked ? 'Undangan berhasil dicabut.' : 'Undangan sudah tidak dapat dicabut.');
    }

    /**
     * Batch PDF: A4 sheets of cards, one per child, with QR codes linking to the
     * invitation page via fragment link (#undangan=code), never a query
     * string or public file.
     */
    public function pdf(Request $request, PrestasiInvitationBatch $batch): Response
    {
        $this->ensureSuperadmin($request);

        $qrGenerator = new PtspQrCodeGenerator;

        $rows = [];

        foreach ($batch->invitations()->orderBy('id')->get() as $invitation) {
            if (! $invitation->isUsable()) {
                continue;
            }

            $code = $this->invitations->reveal($invitation);

            $rows[] = [
                'code' => $code,
                // DomPDF ignores inline SVG, so the QR is passed as an image source.
                'qr' => 'data:image/svg+xml;base64,'.base64_encode($qrGenerator->generate(route('invitation.register').'#undangan='.$code, 240)),
            ];
        }

        abort_if($rows === [], 404, 'Tidak ada undangan yang masih berlaku pada kelompok ini.');

        $this->invitations->audit('prestasi_invitation_batch_pdf_downloaded', $batch, $request->user(), [
            'rows' => count($rows),
        ]);

        $pdf = Pdf::loadView('admin.prestasi-invitations.batch-pdf', [
            'batch' => $batch,
            'rows' => $rows,
        ])->setPaper('a4');

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="undangan-'.$batch->id.'.pdf"',
            'Cache-Control' => 'no-store, max-age=0',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
