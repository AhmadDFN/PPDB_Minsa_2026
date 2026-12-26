<?php

declare(strict_types=1);

namespace App\Http\Controllers\Interview;

use App\Http\Controllers\Controller;
use App\Models\AdmissionPeriod;
use App\Models\InterviewAssignment;
use App\Models\InterviewBatch;
use App\Models\Registration;
use App\Services\Interview\InterviewAccessService;
use App\Services\Interview\InterviewAttendanceService;
use App\Services\Interview\InterviewScheduleService;
use App\Support\ListPageSize;
use App\Support\ScannedRegistrationNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

class InterviewAttendanceController extends Controller
{
    public function index(Request $request, InterviewAttendanceService $service): Response
    {
        abort_unless(InterviewScheduleService::operator($request->user()), 403);
        $data = $request->validate(['batch_id' => ['nullable', 'integer', 'min:1'], 'number' => ['nullable', 'regex:/\A[0-9]{1,12}\z/']]);
        $period = AdmissionPeriod::query()->where('is_active', true)->first();
        $batches = InterviewBatch::query()->where('admission_period_id', $period?->id)->where('is_active', true)->orderBy('batch_number')->get();
        $batch = isset($data['batch_id']) ? $batches->firstWhere('id', (int) $data['batch_id']) : null;
        abort_if(isset($data['batch_id']) && ! $batch, 403);
        $number = $data['number'] ?? '';
        $rows = null;
        if ($batch) {
            $field = $batch->schedule_kind === 'psychology' ? 'psychology_batch_id' : 'interview_batch_id';
            $rows = Registration::query()->where('admission_period_id', $period->id)->where($field, $batch->id)
                ->whereNotNull('registration_number')->with('applicant:id,full_name')
                ->when($number !== '', fn ($q) => $q->where('registration_number', $number))
                ->orderBy('queue_sequence')->orderBy('id')->paginate(ListPageSize::resolve($request))->withQueryString()
                ->through(function (Registration $registration) use ($request, $service, $batch): array {
                    $status = null;
                    try {
                        $status = $service->status($request->user(), $registration, $batch);
                    } catch (HttpException $e) {
                        if ($e->getStatusCode() !== 403 || ! InterviewScheduleService::operator($request->user())) {
                            throw $e;
                        }
                    }

                    return ['number' => $registration->registration_number, 'name' => $registration->applicant?->full_name, 'status' => $status];
                });
        }

        return response()->view('admin.interview-attendance.index', compact('batches', 'batch', 'number', 'rows'))->header('Cache-Control', 'private, no-store');
    }

    public function lookup(Request $request, InterviewAccessService $access, InterviewAttendanceService $service): Response
    {
        $request->merge(['identifier' => ScannedRegistrationNumber::normalize($request->input('identifier'))]);
        $data = $request->validate(['assignment_id' => ['required', 'integer', 'min:1'], 'identifier' => ['required', 'regex:/\A[0-9]{1,12}\z/']]);
        $allowed = collect($access->assignmentsFor($request->user()))->firstWhere('id', (int) $data['assignment_id']);
        abort_unless($allowed, 403);
        $assignment = InterviewAssignment::query()->with(['stage', 'batch'])->findOrFail($data['assignment_id']);
        $number = $data['identifier'];
        $registration = Registration::query()->where('admission_period_id', $assignment->stage->admission_period_id)
            ->where('registration_number', $number)->first();
        abort_unless($registration, 403);
        $batch = $assignment->batch;
        $status = $service->status($request->user(), $registration, $batch);

        return response()->view('interview.attendance', compact('number', 'batch', 'status'))->header('Cache-Control', 'private, no-store');
    }

    public function status(Request $request, Registration $registration, InterviewBatch $batch, InterviewAttendanceService $service): JsonResponse
    {
        return $this->result($service->status($request->user(), $registration, $batch));
    }

    public function checkIn(Request $request, Registration $registration, InterviewBatch $batch, InterviewAttendanceService $service): JsonResponse|RedirectResponse
    {
        $data = $request->validate(['data_revision' => ['required', 'integer', 'min:0'], 'schedule_revision' => ['required', 'integer', 'min:0']]);
        $result = $service->checkIn($request->user(), $registration, $batch, (int) $data['data_revision'], (int) $data['schedule_revision']);
        if (! $request->expectsJson()) {
            return $request->routeIs('admin.*')
                ? redirect()->route('admin.interview-attendance.index', ['batch_id' => $batch->id])->with('success', 'Kehadiran tercatat.')
                : redirect()->route('interview.index')->with('success', 'Kehadiran tercatat. Periksa status dokumen fisik sebelum penilaian.');
        }

        return $this->result($result);
    }

    public function physical(Request $request, Registration $registration, InterviewBatch $batch, InterviewAttendanceService $service): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'data_revision' => ['required', 'integer', 'min:0'], 'schedule_revision' => ['required', 'integer', 'min:0'],
            'expected_revision' => ['required', 'integer', 'min:0'], 'physical' => ['required', 'in:matched,mismatch'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $result = $service->recordPhysical($request->user(), $registration, $batch, (int) $data['data_revision'], (int) $data['schedule_revision'], (int) $data['expected_revision'], $data['physical'], $data['reason']);
        if (! $request->expectsJson()) {
            return redirect()->route('admin.interview-attendance.index', ['batch_id' => $batch->id])->with('success', 'Pemeriksaan fisik tercatat.');
        }

        return $this->result($result);
    }

    private function result(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }
}
