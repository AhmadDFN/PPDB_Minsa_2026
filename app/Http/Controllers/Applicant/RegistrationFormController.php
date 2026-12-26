<?php

declare(strict_types=1);

namespace App\Http\Controllers\Applicant;

use App\Actions\Applicant\SaveApplicantAddressAction;
use App\Actions\Applicant\SaveApplicantEducationAction;
use App\Actions\Applicant\SaveApplicantParentsAction;
use App\Actions\Applicant\SelectAdmissionProgramAction;
use App\Actions\Applicant\UpdateApplicantBiodataAction;
use App\Actions\Registration\ChangeRegistrationProgramAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Applicant\SelectProgramRequest;
use App\Http\Requests\Applicant\UpdateAddressRequest;
use App\Http\Requests\Applicant\UpdateBiodataRequest;
use App\Http\Requests\Applicant\UpdateEducationRequest;
use App\Http\Requests\Applicant\UpdateParentsRequest;
use App\Models\Registration;
use App\Models\SystemSetting;
use App\Services\Applicant\ApplicantProfileService;
use App\Services\Applicant\FamilyContactService;
use App\Services\Registration\RegistrationEditService;
use App\Services\Registration\SectionDraftService;
use App\Support\NikManager;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

class RegistrationFormController extends Controller
{
    public function __construct(
        protected ApplicantProfileService $profileService,
        protected RegistrationEditService $registrationEditService
    ) {}

    /**
     * Step 1: Student Biodata Form.
     */
    public function editBiodata(Request $request): View
    {
        $this->prepareDraftPage($request, 'biodata');
        $applicant = $request->user()->applicant;
        $user = $request->user();
        $maskedNik = $user->nik_encrypted ? NikManager::mask($user->getDecryptedNik() ?? '') : '****************';
        $activePeriod = $this->profileService->getActiveAdmissionPeriod($applicant);
        $age = $this->profileService->calculateAge($applicant, $this->registrationEditService->registrationForApplicant($applicant)?->admissionPeriod ?? $activePeriod);

        return view('applicant.form.biodata', [
            'applicant' => $applicant,
            'education' => $applicant->education,
            'maskedNik' => $maskedNik,
            'historicalBiodata' => $this->registrationEditService->registrationForApplicant($applicant)?->isSubmitted() ?? false,
            'age' => $age,
            'currentStep' => 1,
        ]);
    }

    /**
     * Step 1: Update Student Biodata.
     */
    public function updateBiodata(
        UpdateBiodataRequest $request,
        UpdateApplicantBiodataAction $action
    ): RedirectResponse {
        $applicant = $request->user()->applicant;
        $this->registrationEditService->run(
            $applicant,
            $request->user(),
            $request->ip(),
            $request->userAgent(),
            fn (?Registration $lockedRegistration) => $this->saveSection($request, $lockedRegistration, 'biodata', fn () => $action->execute($applicant, $request->validated(), $lockedRegistration)),
            section: 'biodata',
            expectedDataRevision: $request->integer('expected_data_revision'),
            expectedRegistrationId: $request->integer('registration_id'),
        );

        if ($request->input('nav_action') === 'next') {
            return redirect()->route('applicant.address.edit')
                ->with('success', 'Biodata calon siswa berhasil disimpan. Silakan lanjutkan pengisian alamat domisili.');
        }

        return back()->with('success', 'Biodata calon siswa berhasil diperbarui.');
    }

    /**
     * Step 2: Address Form.
     */
    public function editAddress(Request $request): View
    {
        $this->prepareDraftPage($request, 'address');
        $applicant = $request->user()->applicant;
        $address = $applicant->address;

        return view('applicant.form.address', [
            'applicant' => $applicant,
            'address' => $address,
            'pinRequired' => $address?->distance_to_school_km === null && $this->registrationEditService->registrationForApplicant($applicant)?->family_contact_required,
            'currentStep' => 2,
        ]);
    }

    /**
     * Step 2: Save Address.
     */
    public function updateAddress(
        UpdateAddressRequest $request,
        SaveApplicantAddressAction $action
    ): RedirectResponse {
        $applicant = $request->user()->applicant;
        $this->registrationEditService->run(
            $applicant,
            $request->user(),
            $request->ip(),
            $request->userAgent(),
            fn (?Registration $lockedRegistration) => $this->saveSection($request, $lockedRegistration, 'address', fn () => $action->execute($applicant, $request->validated())),
            section: 'address',
            expectedDataRevision: $request->integer('expected_data_revision'),
            expectedRegistrationId: $request->integer('registration_id'),
        );

        if ($request->input('nav_action') === 'next') {
            return redirect()->route('applicant.parents.edit')
                ->with('success', 'Alamat domisili berhasil disimpan. Silakan lengkapi data orang tua.');
        }

        return back()->with('success', 'Alamat domisili berhasil diperbarui.');
    }

    /**
     * Step 3: Parents & Guardian Form.
     */
    public function editParents(Request $request): View
    {
        $this->prepareDraftPage($request, 'parents');
        $applicant = $request->user()->applicant;
        $father = $applicant->father;
        $mother = $applicant->mother;
        $guardian = $applicant->guardian;

        return view('applicant.form.parents', [
            'applicant' => $applicant,
            'father' => $father,
            'mother' => $mother,
            'guardian' => $guardian,
            'studentAddress' => $applicant->address,
            'currentStep' => 3,
        ]);
    }

    /**
     * Step 3: Save Parents & Guardian.
     */
    public function updateParents(
        UpdateParentsRequest $request,
        SaveApplicantParentsAction $action
    ): RedirectResponse {
        $applicant = $request->user()->applicant;
        $this->registrationEditService->run(
            $applicant,
            $request->user(),
            $request->ip(),
            $request->userAgent(),
            fn (?Registration $lockedRegistration) => $this->saveSection($request, $lockedRegistration, 'parents', fn () => $action->execute($applicant, $request->validated(), $lockedRegistration)),
            section: 'parents',
            expectedDataRevision: $request->integer('expected_data_revision'),
            expectedRegistrationId: $request->integer('registration_id'),
        );

        $registration = $this->registrationEditService->registrationForApplicant($applicant);
        if ($registration?->isDraft() && $registration->family_contact_required) {
            $missing = app(FamilyContactService::class)->errors($applicant->refresh(), true);
            if ($missing !== []) {
                return redirect()->route('applicant.parents.edit')
                    ->with('warning', 'Draf tersimpan. '.implode(' ', $missing).' Isi nomor HP ayah, ibu, atau wali yang menjadi kontak utama.');
            }
        }

        if ($request->input('nav_action') === 'next') {
            return redirect()->route('applicant.education.edit')
                ->with('success', 'Data orang tua / wali berhasil disimpan. Silakan lengkapi riwayat pendidikan asal.');
        }

        return back()->with('success', 'Data orang tua / wali berhasil diperbarui.');
    }

    /**
     * Step 4: Previous Education Form.
     */
    public function editEducation(Request $request): View
    {
        $this->prepareDraftPage($request, 'education');
        $applicant = $request->user()->applicant;
        $education = $applicant->education;

        return view('applicant.form.education', [
            'applicant' => $applicant,
            'education' => $education,
            'currentStep' => 4,
        ]);
    }

    /**
     * Step 4: Save Education.
     */
    public function updateEducation(
        UpdateEducationRequest $request,
        SaveApplicantEducationAction $action
    ): RedirectResponse {
        $applicant = $request->user()->applicant;
        $this->registrationEditService->run(
            $applicant,
            $request->user(),
            $request->ip(),
            $request->userAgent(),
            fn (?Registration $lockedRegistration) => $this->saveSection($request, $lockedRegistration, 'education', fn () => $action->execute($applicant, $request->validated())),
            section: 'education',
            expectedDataRevision: $request->integer('expected_data_revision'),
            expectedRegistrationId: $request->integer('registration_id'),
        );

        if ($request->input('nav_action') === 'next') {
            return redirect()->route('applicant.program.edit')
                ->with('success', 'Riwayat pendidikan asal berhasil disimpan. Silakan pilih program pendidikan.');
        }

        return back()->with('success', 'Riwayat pendidikan asal berhasil diperbarui.');
    }

    private function prepareDraftPage(Request $request, string $section): void
    {
        $applicant = $request->user()->applicant;
        $registration = $this->registrationEditService->registrationForApplicant($applicant);
        if ($registration?->isSubmitted()) {
            $request->attributes->set('manualRevision', $registration->data_revision);
            $request->attributes->set('manualRegistrationId', $registration->id);
            $request->attributes->set('sectionCanEdit', $this->registrationEditService->canEdit($registration, $section));

            return;
        }
        if (! $registration?->isDraft() || ! $registration->pathwayIsOpen()) {
            return;
        }
        $drafts = app(SectionDraftService::class);
        $state = $drafts->withOpenDraft($request->user(), $registration->id, fn ($locked) => $drafts->read($locked, $section));
        if ($request->boolean('restore_draft') && $state['pending'] && ! $request->session()->hasOldInput()) {
            // Current request only; existing Blade old() rendering restores region cascades/conditional controls.
            $request->session()->now('_old_input', $state['fields']);
            $state['restored'] = true;
        }
        unset($state['fields']);
        $state['section'] = $section;
        $state['url'] = route('applicant.draft.show', ['registration' => $registration->id, 'section' => $section]);
        $state['form_action'] = route('applicant.'.$section.'.update');
        // Retain old submitted versions after validation failure instead of silently accepting current ones.
        $state['old_versions'] = $request->session()->hasOldInput('_draft_registration_id') ? [
            'registration_id' => old('_draft_registration_id'),
            'data_revision' => old('_draft_data_revision'),
            'section_revision' => old('_draft_section_revision'),
        ] : null;
        $request->attributes->set('sectionDraftState', $state);
        $request->user()->unsetRelation('applicant');
    }

    private function saveSection(Request $request, ?Registration $registration, string $section, Closure $save): mixed
    {
        $drafts = app(SectionDraftService::class);
        $drafts->beforeManual($registration, $section, [
            'registration_id' => $request->input('_draft_registration_id'),
            'data_revision' => $request->input('_draft_data_revision'),
            'section_revision' => $request->input('_draft_section_revision'),
        ]);
        $result = $save();
        $drafts->afterManual($registration, $section);

        return $result;
    }

    /**
     * Step 5: Program Selection Form.
     */
    public function editProgram(Request $request): View
    {
        $applicant = $request->user()->applicant;
        $registration = $this->registrationEditService->registrationForApplicant($applicant);
        $activePeriod = $registration?->admissionPeriod ?? $this->profileService->getActiveAdmissionPeriod($applicant);

        return view('applicant.form.program', [
            'applicant' => $applicant,
            'activePeriod' => $activePeriod,
            'registration' => $registration,
            'canEditProgram' => $activePeriod !== null && $this->registrationEditService->canEdit($registration, 'program'),
            'currentStep' => 5,
        ]);
    }

    /**
     * Step 5: Save Program Choice.
     */
    public function updateProgram(
        SelectProgramRequest $request,
        SelectAdmissionProgramAction $action
    ): RedirectResponse {
        $applicant = $request->user()->applicant;
        $registration = $this->registrationEditService->registrationForApplicant($applicant);
        if ($registration?->isSubmitted()) {
            if ((int) $request->validated('registration_id') !== $registration->id) {
                throw ValidationException::withMessages(['registration' => 'Pendaftaran berubah. Muat ulang formulir.']);
            }
            app(ChangeRegistrationProgramAction::class)->execute(
                $registration, $request->user(), (int) $request->validated('admission_period_program_id'),
                (int) $request->validated('expected_data_revision')
            );

            return redirect()->route('applicant.dashboard')->with('success', 'Program diubah. Tinjau dan kirim ulang pendaftaran.');
        }
        $activePeriod = $this->profileService->getActiveAdmissionPeriod($applicant);

        if (! $activePeriod) {
            return back()->withErrors([
                'admission_period_program_id' => 'Saat ini tidak ada periode pendaftaran '.SystemSetting::getShortName().' yang aktif.',
            ]);
        }

        try {
            $this->registrationEditService->run(
                $applicant,
                $request->user(),
                $request->ip(),
                $request->userAgent(),
                function (?Registration $locked) use ($applicant, $action, $request, $activePeriod) {
                    if ($locked && $locked->admission_period_id !== $activePeriod->id) {
                        throw new InvalidArgumentException('Periode pendaftaran berubah. Muat ulang formulir.');
                    }

                    return $action->execute($applicant, (int) $request->validated('admission_period_program_id'), $activePeriod);
                },
                section: 'program',
            );

            if ($request->input('nav_action') === 'next') {
                return redirect()->route('applicant.documents.index')
                    ->with('success', 'Pilihan program tersimpan. Silakan lanjutkan dengan mengunggah berkas.');
            }

            return redirect()->route('applicant.dashboard')
                ->with('success', 'Pilihan program pendidikan berhasil disimpan sebagai DRAFT pendaftaran.');
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['admission_period_program_id' => $e->getMessage()]);
        }
    }
}
