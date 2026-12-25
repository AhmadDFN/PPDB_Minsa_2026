<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Http\Controllers\Controller;
use App\Models\AdmissionPeriod;
use App\Models\InterviewAssignment;
use App\Models\InterviewBatch;
use App\Models\InterviewStage;
use App\Models\User;
use App\Services\Interview\InterviewAssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class InterviewAssignmentController extends Controller
{
    private function authorizeManager(Request $request): void
    {
        $actor = $request->user()?->fresh();
        abort_unless($actor && $actor->canManageInterviewScores() && $actor->can('interview.manage_master'), 403);
    }

    private function projection(InterviewAssignment $assignment): array
    {
        return $assignment->only(['id', 'user_id', 'interview_stage_id', 'interview_batch_id', 'is_active', 'can_import']);
    }

    public function index(Request $request): JsonResponse|Response|RedirectResponse
    {
        $this->authorizeManager($request);
        if (! $request->expectsJson()) {
            $period = AdmissionPeriod::query()->where('is_active', true)->first();
            $interviewers = User::query()->where('account_type', AccountType::ADMIN)
                ->where('account_status', AccountStatus::ACTIVE)->role('interviewer')->with('roles')->orderBy('name')->get()
                ->filter(fn ($user) => $user->getRoleNames()->all() === ['interviewer']);
            $stages = InterviewStage::query()->where('admission_period_id', $period?->id)->where('is_active', true)->orderBy('stage_order')->get();
            $batches = InterviewBatch::query()->where('admission_period_id', $period?->id)->where('is_active', true)->orderBy('batch_number')->get();
            $items = InterviewAssignment::query()->with(['user', 'stage', 'batch'])->orderByDesc('id')->paginate(50);

            return response()->view('admin.interview-assignments.index', compact('interviewers', 'stages', 'batches', 'items'))->header('Cache-Control', 'private, no-store');
        }
        $items = InterviewAssignment::query()->orderBy('id')->paginate(50);

        return response()->json($items->through(fn (InterviewAssignment $item) => $this->projection($item)))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, InterviewAssignmentService $service): JsonResponse|Response|RedirectResponse
    {
        $this->authorizeManager($request);
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'interview_stage_id' => ['required', 'integer'],
            'interview_batch_id' => ['required', 'integer'],
            'is_active' => ['required', 'boolean'],
            'can_import' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $assignment = $service->setAssignment($request->user(), User::findOrFail($data['user_id']),
            InterviewStage::findOrFail($data['interview_stage_id']), InterviewBatch::findOrFail($data['interview_batch_id']),
            (bool) $data['is_active'], (bool) $data['can_import'], $data['reason']);

        if (! $request->expectsJson()) {
            return redirect()->route('admin.interview-assignments.index')->with('success', 'Penugasan disimpan.');
        }

        return response()->json($this->projection($assignment))->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, InterviewAssignment $assignment, InterviewAssignmentService $service): JsonResponse|Response|RedirectResponse
    {
        $this->authorizeManager($request);
        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
            'can_import' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $assignment = $service->setAssignment($request->user(), $assignment->user, $assignment->stage, $assignment->batch,
            (bool) $data['is_active'], (bool) $data['can_import'], $data['reason']);

        if (! $request->expectsJson()) {
            return redirect()->route('admin.interview-assignments.index')->with('success', 'Penugasan disimpan.');
        }

        return response()->json($this->projection($assignment))->header('Cache-Control', 'private, no-store');
    }
}
