<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Actions\Registration\SubmitRegistrationAction;
use App\Enums\DocumentVerificationStatus;
use App\Models\AdmissionPeriod;
use App\Models\AdmissionPeriodProgram;
use App\Models\Applicant;
use App\Models\ApplicantAddress;
use App\Models\ApplicantEducation;
use App\Models\ApplicantGuardian;
use App\Models\DocumentRequirement;
use App\Models\Program;
use App\Models\Registration;
use App\Models\RegistrationDocument;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

trait P07ReadyRegistration
{
    protected function readyRegistration(array $attributes = []): Registration
    {
        $period = AdmissionPeriod::query()->where('is_active', true)->first()
            ?? AdmissionPeriod::factory()->active()->create(['start_date' => now()->subDays(7), 'end_date' => now()->addDays(7)]);
        $program = Program::query()->firstOrCreate(['code' => 'REGULER'], ['name' => 'Reguler', 'is_active' => true]);
        $periodProgram = AdmissionPeriodProgram::query()->firstOrCreate(
            ['admission_period_id' => $period->id, 'program_id' => $program->id],
            ['is_active' => true]
        );
        $requirement = DocumentRequirement::query()->where('admission_period_id', $period->id)->where('is_required', true)->first()
            ?? DocumentRequirement::factory()->create(['admission_period_id' => $period->id, 'program_id' => null, 'is_required' => true]);
        $user = User::factory()->applicant()->create(['password_is_initial' => false]);
        $applicant = Applicant::factory()->create(['user_id' => $user->id]);
        ApplicantAddress::factory()->create(['applicant_id' => $applicant->id, 'distance_to_school_km' => 2]);
        ApplicantGuardian::factory()->father()->create(['applicant_id' => $applicant->id]);
        ApplicantGuardian::factory()->mother()->create(['applicant_id' => $applicant->id]);
        ApplicantEducation::factory()->create(['applicant_id' => $applicant->id]);
        $registration = Registration::factory()->create([
            'applicant_id' => $applicant->id, 'admission_period_id' => $period->id, 'admission_period_program_id' => $periodProgram->id,
        ]);
        $doc = RegistrationDocument::factory()->create([
            'registration_id' => $registration->id, 'document_requirement_id' => $requirement->id,
            'verification_status' => DocumentVerificationStatus::PENDING,
        ]);
        Storage::disk('ppdb_private')->put($doc->file_path, '%PDF-test');
        $previous = Carbon::getTestNow();
        if (isset($attributes['submitted_at'])) {
            Carbon::setTestNow($attributes['submitted_at']);
        }
        try {
            return app(SubmitRegistrationAction::class)->execute($user, 'Synthetic guardian', null, null, $registration->id, $registration->data_revision);
        } finally {
            Carbon::setTestNow($previous);
        }
    }
}
