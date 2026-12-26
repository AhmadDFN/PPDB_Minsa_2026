<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\AccountStatus;
use App\Enums\AdmissionPeriodStatus;
use App\Models\AdmissionPeriod;
use App\Models\User;
use App\Services\AdminConfigurationAuditService;
use App\Services\Authentication\PrestasiInvitationService;
use App\Services\Document\DocumentRequirementService;
use App\Services\Document\DocumentUploadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class AdmissionPeriodController
{
    public function __construct(private readonly AdminConfigurationAuditService $audit, private readonly PrestasiInvitationService $invitations) {}

    public function index(): View
    {
        return view('admin.admission-periods.index', ['periods' => AdmissionPeriod::query()->withCount('registrations')->latest('start_date')->paginate(15)]);
    }

    public function create(): View
    {
        return view('admin.admission-periods.create', ['period' => new AdmissionPeriod, 'statuses' => AdmissionPeriodStatus::cases()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $this->validatePrivateCalendar($data);
        try {
            DB::transaction(function () use ($data, $request, &$period): void {
                if ($data['is_active'] && AdmissionPeriod::query()->where('is_active', true)->lockForUpdate()->exists()) {
                    throw ValidationException::withMessages(['status' => 'Masih ada periode aktif. Simpan sebagai draf, lalu aktifkan dari daftar periode.']);
                }
                $private = array_intersect_key($data, array_flip(['prestasi_start_date', 'prestasi_end_date']));
                $period = new AdmissionPeriod(array_diff_key($data, $private));
                $period->forceFill($private)->save();
                $period->ensureInterviewStages();
                if ($private !== [] && $period->prestasi_start_date !== null) {
                    $this->ensureInvitationRequirements($period, $request->user());
                }
                $this->audit->record('admission_period', $period->id, 'created', $request->user(), null, $this->snapshot($period));
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            return back()->withInput()->with('error', 'Perubahan periode gagal disimpan.');
        }

        return redirect()->route('admin.admission-periods.index')->with('success', 'Periode pendaftaran berhasil dibuat.');
    }

    public function edit(AdmissionPeriod $admissionPeriod): View
    {
        return view('admin.admission-periods.edit', ['period' => $admissionPeriod, 'statuses' => AdmissionPeriodStatus::cases()]);
    }

    public function update(Request $request, AdmissionPeriod $admissionPeriod): RedirectResponse
    {
        $data = $this->validated($request);
        $before = $this->snapshot($admissionPeriod);
        if ($data['academic_year'] !== $admissionPeriod->academic_year && $admissionPeriod->registrations()->exists()) {
            return back()->withInput()->with('error', 'Tahun akademik tidak dapat diubah setelah ada pendaftar.');
        }
        try {
            DB::transaction(function () use ($admissionPeriod, $data, $request, $before): void {
                $admissionPeriod = AdmissionPeriod::query()->lockForUpdate()->findOrFail($admissionPeriod->id);
                $this->validatePrivateCalendar($data);
                if ($data['academic_year'] !== $admissionPeriod->academic_year && $admissionPeriod->registrations()->exists()) {
                    throw ValidationException::withMessages(['academic_year' => 'Tahun akademik tidak dapat diubah setelah ada pendaftar.']);
                }
                $oldInvitationEnd = $admissionPeriod->prestasi_end_date;
                $before = $this->snapshot($admissionPeriod);
                $private = array_intersect_key($data, array_flip(['prestasi_start_date', 'prestasi_end_date']));
                // Indeks unik hanya mengizinkan satu periode aktif, jadi lepaskan yang lama lebih dulu.
                if ($data['is_active']) {
                    AdmissionPeriod::query()->where('is_active', true)->where('id', '!=', $admissionPeriod->id)->lockForUpdate()->get();
                    AdmissionPeriod::query()->where('id', '!=', $admissionPeriod->id)->update(['is_active' => false]);
                }
                $admissionPeriod->fill(array_diff_key($data, $private));
                $admissionPeriod->forceFill($private)->save();
                if ($oldInvitationEnd !== null && $admissionPeriod->prestasi_end_date !== null && ! $oldInvitationEnd->eq($admissionPeriod->prestasi_end_date)) {
                    $this->invitations->moveExpiryWithWindow($admissionPeriod, $oldInvitationEnd, $admissionPeriod->prestasi_end_date);
                }
                $admissionPeriod->ensureInterviewStages();
                if ($private !== [] && $admissionPeriod->prestasi_start_date !== null) {
                    $this->ensureInvitationRequirements($admissionPeriod, $request->user());
                }
                $this->audit->record('admission_period', $admissionPeriod->id, 'updated', $request->user(), $before, $this->snapshot($admissionPeriod->fresh()));
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            return back()->withInput()->with('error', 'Perubahan periode gagal disimpan.');
        }

        return redirect()->route('admin.admission-periods.index')->with('success', 'Periode pendaftaran berhasil diperbarui.');
    }

    public function toggle(Request $request, AdmissionPeriod $admissionPeriod): RedirectResponse
    {
        $before = $this->snapshot($admissionPeriod);
        try {
            DB::transaction(function () use ($admissionPeriod, $request, $before): void {
                AdmissionPeriod::query()->where('is_active', true)->lockForUpdate()->get();
                $period = AdmissionPeriod::query()->lockForUpdate()->findOrFail($admissionPeriod->id);
                if (! $period->is_active) {
                    AdmissionPeriod::query()->where('id', '!=', $period->id)->update(['is_active' => false]);
                    $period->forceFill(['is_active' => true, 'status' => AdmissionPeriodStatus::ACTIVE])->save();
                    $period->ensureInterviewStages();
                } else {
                    $period->forceFill(['is_active' => false, 'status' => AdmissionPeriodStatus::CLOSED])->save();
                }
                $this->audit->record('admission_period', $period->id, 'status_changed', $request->user(), $before, $this->snapshot($period->fresh()));
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'Status periode gagal diperbarui.');
        }

        return back()->with('success', 'Status periode berhasil diperbarui.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'academic_year' => ['required', 'string', 'max:15', 'regex:/^\d{4}\/\d{4}$/'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'age_reference_date' => ['required', 'date'],
            'status' => ['required', 'in:draft,active,closed,archived'],
            'description' => ['nullable', 'string'],
            'prestasi_start_date' => ['sometimes', 'nullable', 'date'],
            'prestasi_end_date' => ['sometimes', 'nullable', 'date'],
        ]);
        if (array_key_exists('prestasi_start_date', $data) || array_key_exists('prestasi_end_date', $data)) {
            $actor = $request->user();
            abort_unless($actor && $actor->isAdmin() && $actor->account_status === AccountStatus::ACTIVE
                && $actor->getRoleNames()->all() === ['superadmin'], 403);
            if (! array_key_exists('prestasi_start_date', $data) || ! array_key_exists('prestasi_end_date', $data)) {
                throw ValidationException::withMessages(['prestasi_start_date' => 'Isi atau kosongkan kedua tanggal Jalur Undangan.']);
            }
        }
        $data['is_active'] = $data['status'] === AdmissionPeriodStatus::ACTIVE->value;

        return $data;
    }

    /** Owner decision, 26 Dec 2026: dates stay editable at any time and may overlap with Umum. */
    private function validatePrivateCalendar(array $data): void
    {
        $start = $data['prestasi_start_date'] ?? null;
        $end = $data['prestasi_end_date'] ?? null;
        if (($start === null) !== ($end === null) || ($start !== null && ! Carbon::parse($start)->lt(Carbon::parse($end)))) {
            throw ValidationException::withMessages(['prestasi_start_date' => 'Isi kedua waktu Jalur Undangan, dan waktu selesai harus setelah waktu mulai.']);
        }
    }

    /** Setting the Undangan schedule creates its two reserved requirements when they are absent. */
    private function ensureInvitationRequirements(AdmissionPeriod $period, User $actor): void
    {
        $requirements = [
            DocumentRequirementService::RECOMMENDATION_CODE => ['Surat Rekomendasi', 'Surat rekomendasi dari TK/RA/PAUD asal atau MIN 1 Kota Madiun.', 100],
            DocumentRequirementService::CERTIFICATE_CODE => ['Piagam atau Sertifikat Prestasi', 'Piagam atau sertifikat prestasi milik anak. Wajib untuk Jalur Undangan.', 101],
        ];

        foreach ($requirements as $code => [$name, $description, $order]) {
            $rows = $period->documentRequirements()->whereRaw('UPPER(TRIM(code)) = ?', [$code])->get();
            if ($rows->count() > 1 || ($rows->count() === 1 && (! $rows->first()->is_required || $rows->first()->program_id !== null))) {
                throw ValidationException::withMessages(['prestasi_start_date' => "Persyaratan {$code} harus satu, wajib, dan berlaku untuk semua program sebelum Jalur Undangan dibuka."]);
            }
            if ($rows->isNotEmpty()) {
                continue;
            }

            $requirement = $period->documentRequirements()->create([
                'program_id' => null,
                'code' => $code,
                'name' => $name,
                'description' => $description,
                'is_required' => true,
                'allowed_mimes' => 'application/pdf,image/jpeg,image/png',
                'max_size_kb' => DocumentUploadService::effectiveGlobalLimitKb(),
                'sort_order' => $order,
            ]);
            $this->audit->record('document_requirement', $requirement->id, 'created_for_prestasi', $actor, null, [
                'admission_period_id' => $period->id,
                'code' => $requirement->code,
                'is_required' => true,
                'program_id' => null,
                'allowed_mimes' => $requirement->allowed_mimes,
                'max_size_kb' => $requirement->max_size_kb,
            ]);
        }
    }

    private function snapshot(AdmissionPeriod $period): array
    {
        return ['name' => $period->name, 'academic_year' => $period->academic_year, 'start_date' => $period->start_date?->toISOString(), 'end_date' => $period->end_date?->toISOString(), 'age_reference_date' => $period->age_reference_date?->toDateString(), 'prestasi_start_date' => $period->prestasi_start_date?->toISOString(), 'prestasi_end_date' => $period->prestasi_end_date?->toISOString(), 'status' => $period->status?->value, 'is_active' => $period->is_active];
    }
}
