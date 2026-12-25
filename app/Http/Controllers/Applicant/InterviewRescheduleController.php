<?php

declare(strict_types=1);

namespace App\Http\Controllers\Applicant;

use App\Models\InterviewRescheduleRequest;
use App\Models\Registration;
use App\Services\Interview\InterviewScheduleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class InterviewRescheduleController
{
    public function store(Request $request, Registration $registration, InterviewScheduleService $service): RedirectResponse
    {
        $data = $request->validate(['kind' => 'required|in:common,psychology', 'target_batch_id' => 'required|integer|min:1', 'expected_schedule_revision' => 'required|integer|min:0', 'reason' => 'required|string|max:1000']);
        $service->requestReschedule($registration, $request->user(), $data['kind'], (int) $data['target_batch_id'], (int) $data['expected_schedule_revision'], $data['reason']);

        return back()->with('success', 'Permintaan jadwal ulang dikirim. Jadwal lama tetap berlaku sampai keputusan.');
    }

    public function cancel(Request $request, InterviewRescheduleRequest $rescheduleRequest, InterviewScheduleService $service): RedirectResponse
    {
        $service->cancelReschedule($rescheduleRequest, $request->user());

        return back()->with('success', 'Permintaan dibatalkan.');
    }
}
