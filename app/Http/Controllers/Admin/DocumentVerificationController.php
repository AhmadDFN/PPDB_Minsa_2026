<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Registration\ApproveAndAssignQueueNumberAction;
use App\Enums\DocumentVerificationStatus;
use App\Enums\RegistrationStatus;
use App\Models\AdmissionPeriod;
use App\Models\Program;
use App\Models\Registration;
use App\Models\RegistrationDocument;
use App\Models\RegistrationReviewLease;
use App\Services\AdminConfigurationAuditService;
use App\Services\Document\DocumentRequirementService;
use App\Services\Registration\RegistrationReviewLeaseService;
use App\Services\Registration\VerificationQueueService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class DocumentVerificationController
{
    public function __construct(
        private readonly AdminConfigurationAuditService $audit,
        private readonly RegistrationReviewLeaseService $leases,
        private readonly VerificationQueueService $queue,
    ) {}

    public function index(Request $request): View
    {
        $query = Registration::query()->submitted()->with(['applicant.user', 'admissionPeriod', 'admissionPeriodProgram.program', 'documents.requirement']);
        $query->when($request->filled('search'), fn (Builder $q) => $q->where(fn (Builder $x) => $x->where('registration_number', 'like', '%'.$request->string('search').'%')->orWhereHas('applicant', fn (Builder $a) => $a->where('full_name', 'like', '%'.$request->string('search').'%'))));
        $query->when($request->filled('registration_id'), fn (Builder $q) => $q->whereKey($request->integer('registration_id')));
        $query->when($request->filled('period_id'), fn (Builder $q) => $q->where('admission_period_id', $request->integer('period_id')));
        $query->when($request->filled('program_id'), fn (Builder $q) => $q->whereHas('admissionPeriodProgram', fn (Builder $p) => $p->where('program_id', $request->integer('program_id'))));
        $query->when($request->filled('verification_status'), fn (Builder $q) => $q->whereHas('documents', fn (Builder $d) => $d->where('verification_status', $request->string('verification_status'))));
        // Exact state from readiness, before pagination. Preserve FIFO order within each bucket.
        // School-sized local queue; large-list performance is tracked in DT-09.
        $states = [];
        $buckets = ['ready' => [], 'correction' => [], 'blocked' => [], 'completed' => []];
        foreach ($this->queue->orderByReadyTime($query)->get() as $row) {
            $state = $this->queue->state($row);
            $states[$row->id] = $state;
            $buckets[$state][] = $row;
        }
        $queueState = array_key_exists((string) $request->query('queue'), $buckets) ? (string) $request->query('queue') : null;
        $ordered = collect($queueState === null ? array_merge(...array_values($buckets)) : $buckets[$queueState]);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $registrations = new LengthAwarePaginator($ordered->forPage($page, 15)->values(), $ordered->count(), 15, $page, [
            'path' => $request->url(), 'query' => $request->query(),
        ]);
        $complete = Registration::query()->submitted()->with(['applicant', 'admissionPeriod', 'admissionPeriodProgram.program', 'documents.requirement'])
            ->get()->filter(fn (Registration $row) => in_array($states[$row->id] ?? $this->queue->state($row), ['ready', 'completed'], true)
                && $row->hasAllRequiredDocumentsApproved()
                && app(DocumentRequirementService::class)->missingRequiredUploads($row)->isEmpty())->count();
        $submittedDocumentIds = RegistrationDocument::query()->whereHas('registration', fn (Builder $q) => $q->submitted())->select('id');
        $summary = [
            'complete' => $complete,
            'pending' => (clone $submittedDocumentIds)->where('verification_status', DocumentVerificationStatus::PENDING->value)->count(),
            'approved' => (clone $submittedDocumentIds)->where('verification_status', DocumentVerificationStatus::APPROVED->value)->count(),
            'revision' => (clone $submittedDocumentIds)->whereIn('verification_status', [DocumentVerificationStatus::REVISION_REQUIRED->value, DocumentVerificationStatus::REJECTED->value])->count(),
        ];

        return view('admin.document-verification.index', [
            'registrations' => $registrations,
            'periods' => AdmissionPeriod::latest('start_date')->get(),
            'programs' => Program::where('is_active', true)->orderBy('name')->get(),
            'statuses' => DocumentVerificationStatus::cases(),
            'summary' => $summary,
            'queueState' => $queueState,
            'queueCounts' => array_map(count(...), $buckets),
            'reviewMeta' => $this->reviewMeta($request->user(), $registrations->getCollection(), $states),
        ]);
    }

    public function preview(Registration $registration, RegistrationDocument $document): BinaryFileResponse
    {
        $this->ensureDocument($registration, $document);
        $disk = Storage::disk((string) config('ppdb.documents.disk', 'ppdb_private'));
        abort_unless($disk->exists($document->file_path), 404);
        abort_unless(in_array($document->mime_type, ['application/pdf', 'image/jpeg', 'image/png'], true), 404);

        return response()->file($disk->path($document->file_path), ['Content-Type' => $document->mime_type, 'Content-Disposition' => 'inline', 'Cache-Control' => 'private, no-store, max-age=0', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function approve(Request $request, Registration $registration, RegistrationDocument $document): RedirectResponse
    {
        return $this->changeStatus($request, $registration, $document, DocumentVerificationStatus::APPROVED);
    }

    public function reject(Request $request, Registration $registration, RegistrationDocument $document): RedirectResponse
    {
        return $this->changeStatus($request, $registration, $document, DocumentVerificationStatus::REJECTED);
    }

    public function revision(Request $request, Registration $registration, RegistrationDocument $document): RedirectResponse
    {
        return $this->changeStatus($request, $registration, $document, DocumentVerificationStatus::REVISION_REQUIRED);
    }

    public function history(Registration $registration, RegistrationDocument $document): View
    {
        $this->ensureDocument($registration, $document);

        return view('admin.document-verification.history', ['registration' => $registration, 'document' => $document->load('verificationHistory.actor')]);
    }

    public function approveRegistration(
        Request $request,
        Registration $registration,
        ApproveAndAssignQueueNumberAction $action
    ): RedirectResponse {
        abort_unless($request->user()->can('approve_registration_queue') || $request->user()->can('verify_documents'), 403);
        $data = $request->validate(['review_generation' => ['nullable', 'integer', 'min:1']]);
        try {
            $alreadyVerified = $registration->isVerified();
            $updated = $action->execute($registration, $request->user(), $request->ip(), $request->userAgent(), isset($data['review_generation']) ? (int) $data['review_generation'] : null);

            return back()->with('success', $alreadyVerified
                ? "Pendaftaran sudah disahkan dengan nomor [{$updated->registration_number}]."
                : "Berkas berhasil disahkan. Nomor resmi [{$updated->registration_number}].");
        } catch (ValidationException $e) {
            $msg = collect($e->errors())->flatten()->first() ?? $e->getMessage();

            return back()->with('error', $msg);
        } catch (HttpExceptionInterface $e) {
            if ($e->getStatusCode() === 403 || $e->getStatusCode() === 404) {
                throw $e;
            }

            return back()->with('error', $e->getMessage() !== '' ? $e->getMessage() : 'Lease tinjauan tidak valid.');
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Gagal mengesahkan berkas. Silakan coba lagi atau hubungi administrator sistem.');
        }
    }

    private function changeStatus(Request $request, Registration $registration, RegistrationDocument $document, DocumentVerificationStatus $status): RedirectResponse
    {
        $this->ensureDocument($registration, $document);
        $data = $request->validate([
            'review_generation' => ['required', 'integer', 'min:1'],
            'reason' => [$status === DocumentVerificationStatus::APPROVED ? 'nullable' : 'required', 'string', 'max:255'],
        ]);
        try {
            DB::transaction(function () use ($request, $registration, $document, $status, $data): void {
                AdmissionPeriod::query()->whereKey($registration->admission_period_id)->lockForUpdate()->first();
                $lockedRegistration = Registration::query()->lockForUpdate()->findOrFail($registration->id);
                $this->leases->assertHeld($lockedRegistration, $request->user(), (int) $data['review_generation']);
                $this->queue->assertReady($lockedRegistration);
                $lockedDocument = RegistrationDocument::query()->lockForUpdate()->findOrFail($document->id);
                if ($lockedRegistration->status !== RegistrationStatus::SUBMITTED || $lockedDocument->registration_id !== $lockedRegistration->id) {
                    abort(422, 'Dokumen hanya dapat diverifikasi pada pendaftaran terkirim.');
                }
                if ($lockedDocument->verification_status === $status) {
                    abort(422, 'Status dokumen sudah sama.');
                }
                $before = ['verification_status' => $lockedDocument->verification_status?->value, 'verification_reason' => $lockedDocument->verification_reason];
                $lockedDocument->update(['verification_status' => $status, 'verification_reason' => $data['reason'] ?? null, 'verified_by' => $request->user()->id, 'verified_at' => now()]);
                $lockedDocument->verificationHistory()->create(['actor_id' => $request->user()->id, 'from_status' => $before['verification_status'], 'to_status' => $status, 'reason' => $data['reason'] ?? null, 'created_at' => now()]);
                $this->audit->record('registration_document', $lockedDocument->id, 'verification_'.$status->value, $request->user(), $before, ['verification_status' => $status->value, 'verification_reason' => $data['reason'] ?? null]);
                if ($status !== DocumentVerificationStatus::APPROVED && app(DocumentRequirementService::class)->requiredForRegistration($lockedRegistration)->contains('id', $lockedDocument->document_requirement_id)) {
                    $this->queue->returnForCorrection($lockedRegistration, $request->user(), (int) $data['review_generation']);
                    $this->leases->clearAfterApproval($lockedRegistration, $request->user(), (int) $data['review_generation']);
                }
            });
        } catch (HttpExceptionInterface $e) {
            if ($e->getStatusCode() === 403 || $e->getStatusCode() === 404) {
                throw $e;
            }

            return back()->with('error', $e->getMessage() !== '' ? $e->getMessage() : 'Lease tinjauan tidak valid.');
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first() ?? 'Pendaftaran belum siap.');
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Status verifikasi gagal disimpan.');
        }

        return back()->with('success', 'Status dokumen berhasil diperbarui.');
    }

    /** @return array<int, array<string, mixed>> */
    private function reviewMeta($user, $registrations, array $states): array
    {
        $leases = RegistrationReviewLease::query()->with('owner')->whereIn('registration_id', $registrations->pluck('id'))->get()->keyBy('registration_id');
        $isSuperadmin = $user !== null && $user->getRoleNames()->all() === ['superadmin'];
        $meta = [];
        foreach ($registrations as $registration) {
            $lease = $leases->get($registration->id);
            $active = $lease?->isActive() ?? false;
            $mine = $active && $lease->owner_user_id === $user?->id;
            $state = $states[$registration->id] ?? 'blocked';
            $ready = $state === 'ready';
            $meta[$registration->id] = [
                'state' => $state,
                'ready_at' => $registration->submitted_at?->toISOString(),
                'owner_name' => $active ? $lease->owner?->name : null,
                'generation' => $mine ? $lease->generation : null,
                'expires_at' => $active ? $lease->expires_at?->toISOString() : null,
                'can_acquire' => $ready && ! $active,
                'can_mutate' => $ready && $mine,
                'can_release' => $mine,
                'can_force_release' => $isSuperadmin && $active && ! $mine,
                'can_approve' => $ready && $mine && $registration->hasAllRequiredDocumentsApproved(),
            ];
        }

        return $meta;
    }

    private function ensureDocument(Registration $registration, RegistrationDocument $document): void
    {
        abort_unless($registration->status === RegistrationStatus::SUBMITTED && $document->registration_id === $registration->id, 404);
    }
}
