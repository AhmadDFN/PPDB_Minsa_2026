<?php

declare(strict_types=1);

namespace App\Http\Controllers\Interview;

use App\Http\Controllers\Controller;
use App\Models\InterviewRubric;
use App\Models\InterviewSession;
use App\Models\InterviewStage;
use App\Services\Interview\InterviewScoringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class InterviewAssessmentController extends Controller
{
    private function result(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }

    public function current(Request $request, InterviewSession $session, InterviewScoringService $service): JsonResponse
    {
        return $this->result($service->current($request->user(), $session));
    }

    public function draft(Request $request, InterviewSession $session, InterviewScoringService $service): JsonResponse|RedirectResponse
    {
        return $this->save($request, $session, $service, false);
    }

    public function final(Request $request, InterviewSession $session, InterviewScoringService $service): JsonResponse|RedirectResponse
    {
        return $this->save($request, $session, $service, true);
    }

    private function save(Request $request, InterviewSession $session, InterviewScoringService $service, bool $final): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'data_revision' => ['required', 'integer', 'min:0'], 'schedule_revision' => ['required', 'integer', 'min:0'],
            'expected_revision' => ['required', 'integer', 'min:0'], 'expected_rubric_version' => ['required', 'integer', 'min:1'],
            'values' => ['present', 'array', 'max:3'], 'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $result = $service->save($request->user(), $session, (int) $data['data_revision'],
            (int) $data['schedule_revision'], (int) $data['expected_revision'], (int) $data['expected_rubric_version'], $data['values'], $data['notes'] ?? null, $final);
        if (! $request->expectsJson()) {
            return redirect()->route($final ? 'interview.index' : 'interview.session', $final ? [] : [$session])
                ->with('success', $final ? 'Nilai final terkunci.' : 'Draft disimpan.');
        }

        return $this->result($result);
    }

    public function rubrics(Request $request, InterviewScoringService $service): Response
    {
        $service->authorizeManager($request->user(), 'interview.manage_master');
        $stages = InterviewStage::query()->where('code', 'STAGE_2')->where('stage_order', 2)->where('is_active', true)
            ->whereHas('admissionPeriod', fn ($q) => $q->where('is_active', true))->get();
        $rubrics = InterviewRubric::query()->whereIn('interview_stage_id', $stages->pluck('id'))->get()->keyBy('interview_stage_id');
        $locked = InterviewSession::query()->whereIn('interview_stage_id', $stages->pluck('id'))
            ->where(fn ($q) => $q->whereHas('latestAssessment')->orWhereHas('scores')->orWhereNotNull('notes')
                ->orWhereNotNull('total_score')->orWhere('status', 'COMPLETED'))->distinct()->pluck('interview_stage_id')->all();

        return response()->view('admin.interview-assessment.rubrics', compact('stages', 'rubrics', 'locked'))->header('Cache-Control', 'private, no-store');
    }

    public function configure(Request $request, InterviewStage $stage, InterviewScoringService $service): JsonResponse|RedirectResponse
    {
        $service->authorizeManager($request->user(), 'interview.manage_master');
        $data = $request->validate(['bounds' => ['required', 'array'], 'expected_version' => ['required', 'integer', 'min:0'], 'reason' => ['required', 'string', 'max:500']]);

        $bounds = $data['bounds'];
        if (! $request->expectsJson()) {
            foreach ($bounds as &$range) {
                if (is_array($range)) {
                    foreach ($range as &$value) {
                        if (is_string($value) && preg_match('/\A[0-9]{1,5}\z/', $value) === 1) {
                            $value = (int) $value;
                        }
                    }
                    unset($value);
                }
            }
            unset($range);
        }
        $result = $service->configure($request->user(), $stage, (int) $data['expected_version'], $bounds, $data['reason']);
        if (! $request->expectsJson()) {
            return redirect()->route('admin.interview-assessment.rubrics')->with('success', 'Skala disimpan.');
        }

        return $this->result($result);
    }

    public function reopen(Request $request, InterviewSession $session, InterviewScoringService $service): JsonResponse|RedirectResponse
    {
        $service->authorizeManager($request->user(), 'override_interview_scores');
        $data = $request->validate(['expected_revision' => ['required', 'integer', 'min:1'], 'reason' => ['required', 'string', 'max:500']]);

        $result = $service->reopen($request->user(), $session, (int) $data['expected_revision'], $data['reason']);
        if (! $request->expectsJson()) {
            return redirect()->route('admin.interview-recaps.index')->with('success', 'Nilai dibuka kembali sebagai draft.');
        }

        return $this->result($result);
    }

    public function history(Request $request, InterviewSession $session, InterviewScoringService $service): JsonResponse
    {
        return $this->result($service->history($request->user(), $session));
    }
}
