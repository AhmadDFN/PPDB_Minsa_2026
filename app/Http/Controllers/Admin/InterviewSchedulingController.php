<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Models\AdmissionPeriod;
use App\Models\InterviewBatch;
use App\Models\InterviewRescheduleRequest;
use App\Models\Registration;
use App\Services\Interview\InterviewScheduleService;
use App\Support\ListFilter;
use App\Support\ListPageSize;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class InterviewSchedulingController
{
    public function __construct(private readonly InterviewScheduleService $service) {}

    public function index(Request $request): View
    {
        abort_unless(InterviewScheduleService::operator($request->user()), 403);
        $period = $request->filled('period_id') ? AdmissionPeriod::findOrFail($request->integer('period_id')) : (AdmissionPeriod::where('is_active', true)->first() ?? AdmissionPeriod::latest('start_date')->first());
        $search = ListFilter::text($request, 'search');
        $registrations = Registration::query()->where('admission_period_id', $period?->id ?? 0)
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('registration_number', 'like', "%{$search}%")
                ->orWhereHas('applicant', fn (Builder $applicant) => $applicant->where('full_name', 'like', "%{$search}%"))))
            ->when($request->query('placement') === 'missing', fn (Builder $query) => $query->where(fn (Builder $missing) => $missing
                ->whereNull('interview_batch_id')
                ->orWhere(fn (Builder $unggulan) => $unggulan->whereNull('psychology_batch_id')
                    ->whereHas('admissionPeriodProgram.program', fn (Builder $program) => $program->where('code', 'UNGGULAN')))))
            ->when($request->filled('batch_id'), fn (Builder $query) => $query->where(fn (Builder $placed) => $placed
                ->where('interview_batch_id', $request->integer('batch_id'))->orWhere('psychology_batch_id', $request->integer('batch_id'))))
            ->whereNotNull('registration_number')->whereNotNull('verified_at')->with(['admissionPeriodProgram.program', 'interviewBatch', 'psychologyBatch'])
            ->orderBy('queue_sequence')->paginate(ListPageSize::resolve($request))->withQueryString()->through(fn (Registration $reg) => [
                'id' => $reg->id, 'registration_number' => $reg->registration_number, 'program_name' => $reg->admissionPeriodProgram?->program?->name,
                'current_slot' => implode(' / ', array_filter([$reg->interviewBatch?->title, $reg->psychologyBatch?->title])),
                'status' => $this->service->allRequiredPublished($reg) ? 'Diterbitkan' : 'Menunggu / belum lengkap',
                'schedule_revision' => $reg->schedule_revision,
            ]);
        $batches = InterviewBatch::query()->where('admission_period_id', $period?->id ?? 0)->where('is_active', true)->orderBy('interview_date')->orderBy('id')->get()->map(fn (InterviewBatch $batch) => [
            'id' => $batch->id, 'kind' => $batch->schedule_kind, 'title' => $batch->title, 'date' => $batch->interview_date->toDateString(),
            'start_time' => $batch->start_time, 'end_time' => $batch->end_time, 'quota' => $batch->quota, 'assigned' => $batch->assignedCount(), 'reserved' => $batch->reserved_slots, 'available' => max(0, $batch->quota - $batch->assignedCount()),
        ]);
        $requests = InterviewRescheduleRequest::query()->whereHas('registration', fn ($q) => $q->where('admission_period_id', $period?->id ?? 0))
            ->where('status', 'pending')->with(['registration:id,registration_number', 'targetBatch:id,title', 'oldBatch:id,title'])->orderBy('id')->limit(100)->get()->map(fn ($row) => [
                'id' => $row->id, 'registration_number' => $row->registration?->registration_number, 'kind' => $row->kind, 'status' => $row->status,
                'old_title' => $row->oldBatch?->title, 'target_title' => $row->targetBatch?->title, 'reason' => $row->reason,
            ]);

        return view('admin.interview-scheduling.index', compact('period', 'registrations', 'batches', 'requests', 'search') + ['canManageSettings' => InterviewScheduleService::operator($request->user(), true)]);
    }

    public function assign(Request $request, Registration $registration): RedirectResponse
    {
        $data = $request->validate(['kind' => 'required|in:common,psychology', 'batch_id' => 'required|integer|min:1', 'expected_schedule_revision' => 'required|integer|min:0', 'reason' => 'required|string|max:1000']);
        $this->service->assign($registration, $request->user(), $data['kind'], (int) $data['batch_id'], (int) $data['expected_schedule_revision'], $data['reason']);

        return back()->with('success', 'Jadwal ditetapkan.');
    }

    public function swap(Request $request): RedirectResponse
    {
        $data = $request->validate(['kind' => 'required|in:common,psychology', 'registration_id' => 'required|integer|min:1', 'other_registration_id' => 'required|integer|min:1', 'expected_schedule_revision' => 'required|integer|min:0', 'other_expected_schedule_revision' => 'required|integer|min:0', 'reason' => 'required|string|max:1000']);
        $this->service->swap(Registration::findOrFail($data['registration_id']), Registration::findOrFail($data['other_registration_id']), $request->user(), $data['kind'], (int) $data['expected_schedule_revision'], (int) $data['other_expected_schedule_revision'], $data['reason']);

        return back()->with('success', 'Jadwal ditukar.');
    }

    public function publish(Request $request, Registration $registration): RedirectResponse
    {
        $data = $request->validate(['kind' => 'required|in:common,psychology', 'published' => 'required|boolean', 'expected_schedule_revision' => 'required|integer|min:0', 'reason' => 'required|string|max:1000']);
        $this->service->publish($registration, $request->user(), $data['kind'], $request->boolean('published'), (int) $data['expected_schedule_revision'], $data['reason']);

        return back()->with('success', 'Status publikasi diperbarui.');
    }

    public function fill(Request $request, InterviewBatch $interviewBatch): RedirectResponse
    {
        $request->validate(['reason' => 'required|string|max:1000']);
        $count = $this->service->fillBatch($interviewBatch, $request->user(), $request->string('reason')->toString());

        return back()->with('success', "$count penempatan dibuat.");
    }

    public function publishBatch(Request $request, InterviewBatch $interviewBatch): RedirectResponse
    {
        $data = $request->validate(['reason' => 'required|string|max:1000']);
        $count = $this->service->publishBatch($interviewBatch, $request->user(), $data['reason']);

        return back()->with('success', "$count penempatan diproses.");
    }

    public function decide(Request $request, InterviewRescheduleRequest $rescheduleRequest): RedirectResponse
    {
        $data = $request->validate(['decision' => 'required|in:approve,reject', 'reason' => 'required|string|max:1000']);
        $this->service->decideReschedule($rescheduleRequest, $request->user(), $data['decision'], $data['reason']);

        return back()->with('success', 'Permintaan diproses.');
    }

    public function settings(Request $request, AdmissionPeriod $admissionPeriod): RedirectResponse
    {
        $data = $request->validate(['mode' => 'required|in:immediate,manual,scheduled', 'publish_at' => 'nullable|required_if:mode,scheduled|date']);
        $this->service->setPublicationMode($admissionPeriod, $request->user(), $data['mode'], empty($data['publish_at']) ? null : Carbon::parse($data['publish_at']));

        return back()->with('success', 'Mode publikasi diperbarui.');
    }
}
