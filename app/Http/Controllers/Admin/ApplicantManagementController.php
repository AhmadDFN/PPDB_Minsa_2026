<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Authentication\ChangeApplicantPhoneAction;
use App\Actions\Registration\ChangeRegistrationProgramAction;
use App\Enums\RegistrationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ChangeApplicantPhoneRequest;
use App\Models\AdmissionPeriod;
use App\Models\Applicant;
use App\Models\Program;
use App\Models\Registration;
use App\Models\RegistrationDocument;
use App\Services\Document\DocumentRequirementService;
use App\Support\ListFilter;
use App\Support\ListPageSize;
use App\Support\NikManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ApplicantManagementController extends Controller
{
    public function __construct(
        private readonly DocumentRequirementService $requirementService,
    ) {}

    /**
     * Display a paginated, searchable, and filterable list of applicants.
     */
    public function index(Request $request): View
    {
        $query = Registration::query()
            ->with([
                'applicant.user',
                'admissionPeriod',
                'admissionPeriodProgram.program',
            ]);

        // 1. Text Search: Student Name, Registration Number, or 16-digit NIK
        $search = ListFilter::text($request, 'search');
        if ($search !== '') {
            $cleanNumeric = preg_replace('/\D/', '', $search);

            $query->where(function (Builder $builder) use ($search, $cleanNumeric) {
                // Search by registration number
                $builder->where('registration_number', 'like', "%{$search}%");

                // Search by student full name
                $builder->orWhereHas('applicant', function (Builder $applicantQuery) use ($search) {
                    $applicantQuery->where('full_name', 'like', "%{$search}%");
                });

                // If input looks like a valid 16-digit NIK, search deterministically via lookup hash
                if (strlen($cleanNumeric) === 16) {
                    try {
                        $nikHash = NikManager::hash($cleanNumeric);
                        $builder->orWhereHas('applicant.user', function (Builder $userQuery) use ($nikHash) {
                            $userQuery->where('nik_lookup_hash', $nikHash);
                        });
                    } catch (\Throwable) {
                        // Ignore hash failure, search was handled by text conditions
                    }
                }
            });
        }

        // 2. Filter by Admission Period
        if ($request->filled('period_id')) {
            $query->where('admission_period_id', $request->integer('period_id'));
        }

        // 3. Filter by Program
        if ($request->filled('program_id')) {
            $programId = $request->integer('program_id');
            $query->whereHas('admissionPeriodProgram', function (Builder $appQuery) use ($programId) {
                $appQuery->where('program_id', $programId);
            });
        }

        // 4. Filter by pathway
        $pathway = in_array($request->input('pathway'), ['umum', 'prestasi'], true) ? $request->input('pathway') : '';
        $query->when($pathway !== '', fn (Builder $builder) => $builder->where('pathway', $pathway));

        // Tab counts follow every filter above, but not the status tab itself.
        $counts = (clone $query)->setEagerLoads([])->toBase()->selectRaw('COUNT(*) AS all_rows,
            SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS submitted_rows,
            SUM(CASE WHEN status = ? AND verified_at IS NULL THEN 1 ELSE 0 END) AS unverified_rows',
            [RegistrationStatus::SUBMITTED->value, RegistrationStatus::SUBMITTED->value])->first();
        $statusCounts = [
            '' => (int) $counts->all_rows,
            'SUBMITTED' => (int) $counts->submitted_rows,
            'UNVERIFIED' => (int) $counts->unverified_rows,
            'VERIFIED' => (int) $counts->submitted_rows - (int) $counts->unverified_rows,
            'DRAFT' => (int) $counts->all_rows - (int) $counts->submitted_rows,
        ];

        // 5. Filter by status tab
        $status = strtoupper(ListFilter::text($request, 'status'));
        $status = array_key_exists($status, $statusCounts) ? $status : '';
        match ($status) {
            'DRAFT', 'SUBMITTED' => $query->where('status', $status),
            'UNVERIFIED' => $query->where('status', RegistrationStatus::SUBMITTED->value)->whereNull('verified_at'),
            'VERIFIED' => $query->where('status', RegistrationStatus::SUBMITTED->value)->whereNotNull('verified_at'),
            default => null,
        };

        $sort = in_array($request->input('sort'), ['oldest', 'name', 'number'], true) ? $request->input('sort') : '';
        match ($sort) {
            'oldest' => $query->orderByRaw('CASE WHEN submitted_at IS NULL THEN 1 ELSE 0 END')->orderBy('submitted_at'),
            'name' => $query->orderBy(Applicant::query()->select('full_name')->whereColumn('applicants.id', 'registrations.applicant_id')),
            'number' => $query->orderByRaw('CASE WHEN registration_number IS NULL THEN 1 ELSE 0 END')->orderBy('registration_number'),
            // Default: submitted registrations first, latest submission first, then newest draft.
            default => $query->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [RegistrationStatus::SUBMITTED->value])->orderByDesc('submitted_at'),
        };
        $registrations = $query
            ->orderByDesc('id')
            ->paginate(ListPageSize::resolve($request))
            ->withQueryString();

        // Derived age info per row (runtime, not persisted). Applicant & admissionPeriod are eager loaded above,
        // so this loop triggers no additional queries (no N+1).
        $now = now();
        $registrations->getCollection()->transform(function (Registration $reg) use ($now): Registration {
            $applicant = $reg->applicant;
            $period = $reg->admissionPeriod;

            $reg->age_now = $applicant?->calculateAgeAt($now);
            $reg->age_reference = $applicant && $period?->age_reference_date
                ? $applicant->calculateAgeAt($period->age_reference_date)
                : null;

            return $reg;
        });

        // Filter options for dropdowns
        $periods = AdmissionPeriod::query()
            ->orderByDesc('is_active')
            ->orderByDesc('start_date')
            ->get(['id', 'name', 'academic_year', 'is_active', 'status']);

        $programs = Program::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        return view('admin.applicants.index', [
            'registrations' => $registrations,
            'periods' => $periods,
            'programs' => $programs,
            'filters' => [
                'search' => $search,
                'period_id' => ListFilter::text($request, 'period_id'),
                'program_id' => ListFilter::text($request, 'program_id'),
                'pathway' => $pathway,
                'status' => $status,
                'sort' => $sort,
            ],
            'statusCounts' => $statusCounts,
        ]);
    }

    /**
     * Display comprehensive details of a single registration across 11 structured sections.
     */
    public function show(Registration $registration): View
    {
        $registration->loadMissing([
            'applicant.user',
            'applicant.address',
            'applicant.father',
            'applicant.mother',
            'applicant.guardian',
            'applicant.education',
            'admissionPeriod',
            'admissionPeriodProgram.program',
            'documents.requirement',
            'documents.revisions',
            'consent',
            'logs.user',
            'reopenWindows',
        ]);

        $applicant = $registration->applicant;
        $period = $registration->admissionPeriod;

        // Dynamic age calculation at period reference date
        $ageInfo = null;
        if ($applicant && $period) {
            $refDate = $period->age_reference_date ?? $period->start_date ?? now();
            $ageInfo = $applicant->calculateAgeAt($refDate);
        }

        // Requirements list for this period and program — effective rules from the
        // domain service so admin view matches applicant view, submit and gates.
        $allRequirements = $registration
            ? $this->requirementService->forRegistration($registration)
            : collect();

        return view('admin.applicants.show', [
            'registration' => $registration,
            'applicant' => $applicant,
            'period' => $period,
            'ageInfo' => $ageInfo,
            'allRequirements' => $allRequirements,
            'canEditProgramChange' => app(ChangeRegistrationProgramAction::class)->canChange($registration, request()->user()),
            'programOptions' => $period?->periodPrograms()->where('is_active', true)
                ->whereHas('program', fn ($query) => $query->where('is_active', true))->with('program')->get() ?? collect(),
        ]);
    }

    public function changePhone(
        ChangeApplicantPhoneRequest $request,
        Applicant $applicant,
        ChangeApplicantPhoneAction $action
    ): RedirectResponse {
        $registration = $applicant->registrations()->latest('id')->firstOrFail();

        try {
            $action->execute(
                $applicant,
                $request->user(),
                (string) $request->validated('phone'),
                (string) $request->validated('reason'),
                $request->boolean('identity_verified'),
            );
        } catch (\InvalidArgumentException $exception) {
            return back()->withErrors(['phone' => $exception->getMessage()]);
        }

        return redirect()->route('admin.applicants.show', $registration)
            ->with('success', 'Nomor telepon pendaftar berhasil diperbarui setelah verifikasi identitas PTSP.');
    }

    /**
     * Preview an applicant uploaded document securely in browser.
     */
    public function previewDocument(Registration $registration, RegistrationDocument $document): BinaryFileResponse
    {
        abort_unless($document->registration_id === $registration->id, 404);

        $diskName = (string) config('ppdb.documents.disk', 'ppdb_private');
        $disk = Storage::disk($diskName);
        abort_unless($disk->exists($document->file_path), 404);

        $path = $disk->path($document->file_path);

        return response()->file($path, [
            'Content-Type' => $document->mime_type,
            'Content-Disposition' => 'inline; filename="'.addslashes($document->original_name).'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Download an applicant uploaded document securely.
     */
    public function downloadDocument(Registration $registration, RegistrationDocument $document): StreamedResponse
    {
        abort_unless($document->registration_id === $registration->id, 404);

        $diskName = (string) config('ppdb.documents.disk', 'ppdb_private');
        $disk = Storage::disk($diskName);
        abort_unless($disk->exists($document->file_path), 404);

        return $disk->download($document->file_path, $document->original_name, [
            'Content-Type' => $document->mime_type,
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
