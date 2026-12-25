<?php

declare(strict_types=1);

namespace App\Actions\Interview;

use App\Models\InterviewAssignment;
use App\Models\Registration;
use App\Models\User;
use App\Services\Interview\InterviewAccessService;

class LookupApplicantForInterviewAction
{
    public function __construct(private readonly InterviewAccessService $access) {}

    public function execute(User $interviewer, string $identifier, int $assignmentId): array
    {
        $allowed = collect($this->access->assignmentsFor($interviewer))->firstWhere('id', $assignmentId);
        abort_unless($allowed, 403);
        $assignment = InterviewAssignment::query()->with('stage')->findOrFail($assignmentId);
        // Q16: QR/barcode and manual lookup both use the exact official numeric number.
        $number = trim($identifier);
        abort_unless(preg_match('/\A[0-9]+\z/', $number) === 1, 403);
        $registration = Registration::query()
            ->where('admission_period_id', $assignment->stage->admission_period_id)
            ->where('registration_number', $number)->first();
        abort_unless($registration, 403);
        $authorized = $this->access->assertRegistration($interviewer, $registration, $assignment->stage);
        abort_unless($authorized->id === $assignment->id, 403);

        return ['registration' => $registration, 'stage' => $assignment->stage, 'assignment_id' => $assignment->id];
    }
}
