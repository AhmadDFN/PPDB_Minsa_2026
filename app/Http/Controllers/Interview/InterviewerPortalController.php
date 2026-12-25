<?php

declare(strict_types=1);

namespace App\Http\Controllers\Interview;

use App\Actions\Interview\LookupApplicantForInterviewAction;
use App\Actions\Interview\StartInterviewSessionAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Interview\LookupApplicantRequest;
use App\Models\AdmissionPeriod;
use App\Models\InterviewAssessmentRevision;
use App\Models\InterviewSession;
use App\Models\InterviewStage;
use App\Models\Registration;
use App\Models\RegistrationDocument;
use App\Services\Interview\InterviewAccessService;
use App\Services\Interview\InterviewAttendanceService;
use App\Services\Interview\InterviewScoringService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

class InterviewerPortalController extends Controller
{
    public function __construct(private readonly InterviewAccessService $access) {}

    public function index(): Response
    {
        $user = auth()->user();
        $assignments = $this->access->assignmentsFor($user);
        $stage = $assignments ? InterviewStage::find($assignments[0]['stage_id']) : null;
        $activeSession = null;
        $completedTodayCount = 0;
        foreach (InterviewSession::query()->where('interviewer_id', $user->id)
            ->whereIn('interview_assignment_id', array_column($assignments, 'id'))
            ->where('status', 'IN_PROGRESS')->latest('started_at')->cursor() as $session) {
            try {
                $assignment = $this->access->assertSession($user, $session);
                app(InterviewAttendanceService::class)->assertReady($session->registration, $assignment->batch);
                $activeSession = $session->load(['registration.applicant', 'registration.admissionPeriodProgram.program']);
                break;
            } catch (HttpException $e) {
                if (! in_array($e->getStatusCode(), [403, 409], true)) {
                    throw $e;
                }
            }
        }

        foreach (InterviewSession::query()->where('interviewer_id', $user->id)
            ->whereIn('interview_assignment_id', array_column($assignments, 'id'))
            ->where('status', 'COMPLETED')->whereDate('completed_at', today())
            ->get(['id', 'registration_id', 'interview_stage_id', 'interview_assignment_id']) as $completed) {
            try {
                if ($completed->registration && $completed->stage &&
                    $this->access->assertRegistration($user, $completed->registration, $completed->stage)->id === (int) $completed->interview_assignment_id) {
                    $completedTodayCount++;
                }
            } catch (HttpException $e) {
                if (! in_array($e->getStatusCode(), [403, 409], true)) {
                    throw $e;
                }
            }
        }

        return response()->view('interview.index', compact('stage', 'assignments', 'activeSession', 'completedTodayCount'))->header('Cache-Control', 'private, no-store');
    }

    public function lookup(LookupApplicantRequest $request, LookupApplicantForInterviewAction $lookupAction, StartInterviewSessionAction $startAction): RedirectResponse
    {
        $result = $lookupAction->execute($request->user(), $request->validated('identifier'), (int) $request->validated('assignment_id'));
        $session = $startAction->execute($request->user(), $result['registration'], $result['stage'], $result['assignment_id']);

        return redirect()->route('interview.session', $session);
    }

    public function showSession(InterviewSession $session): Response
    {
        $assignment = $this->access->assertSession(auth()->user(), $session);
        app(InterviewAttendanceService::class)->assertReady($session->registration, $assignment->batch);
        $session = $session->fresh()->load([
            'registration.applicant', 'registration.admissionPeriodProgram.program', 'stage',
        ]);

        $assessment = null;
        try {
            $assessment = app(InterviewScoringService::class)->current(auth()->user(), $session);
        } catch (HttpException $e) {
            if ($e->getStatusCode() !== 409) {
                throw $e;
            }
        }

        return response()->view('interview.session', ['session' => $session, 'assessment' => $assessment, 'sessionBatch' => $assignment->batch])->header('Cache-Control', 'private, no-store');
    }

    public function cancelSession(InterviewSession $session): RedirectResponse
    {
        $user = auth()->user();
        DB::transaction(function () use ($user, $session): void {
            $registration = $session->registration;
            abort_unless($registration, 403);
            AdmissionPeriod::query()->lockForUpdate()->findOrFail($registration->admission_period_id);
            Registration::query()->lockForUpdate()->findOrFail($registration->id);
            $locked = InterviewSession::query()->lockForUpdate()->findOrFail($session->id);
            $this->access->assertSession($user, $locked);
            // Preserve draft and final data. Only an empty in-progress session is cancellable.
            abort_if(InterviewAssessmentRevision::query()->where('interview_session_id', $locked->id)->exists() || $locked->scores()->exists() || $locked->notes !== null || $locked->total_score !== null || $locked->average_score !== null, 409, 'Sesi berisi penilaian dan tidak dapat dibatalkan.');
            $locked->delete();
        });

        return redirect()->route('interview.index')->with('info', 'Sesi kosong dibatalkan.');
    }

    public function submitSession(Request $request, InterviewSession $session): RedirectResponse
    {
        $this->access->assertSession($request->user(), $session);
        // P09B owns the approved stage-specific scoring, draft/final and physical check-in contract.
        // Do not expose the legacy 0–100 finalization path while that dependency is missing.
        abort(409, 'Gunakan endpoint penilaian berversi; formulir legacy dinonaktifkan.');
    }

    public function photo(InterviewSession $session): BinaryFileResponse|Response
    {
        $assignment = $this->access->assertSession(auth()->user(), $session);
        app(InterviewAttendanceService::class)->assertReady($session->registration, $assignment->batch);
        $photoDoc = RegistrationDocument::query()->where('registration_id', $session->registration_id)
            ->whereHas('requirement', fn ($query) => $query->where('code', 'FOTO'))->first();
        if ($photoDoc) {
            $disk = Storage::disk((string) config('ppdb.documents.disk', 'ppdb_private'));
            if ($disk->exists($photoDoc->file_path)) {
                return response()->file($disk->path($photoDoc->file_path), [
                    'Content-Type' => $photoDoc->mime_type,
                    'Content-Disposition' => 'inline',
                    'Cache-Control' => 'private, no-store, max-age=0',
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            }
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 160"><rect width="120" height="160" fill="#f1f5f9"/><circle cx="60" cy="55" r="28" fill="#cbd5e1"/><text x="60" y="150" font-size="9" text-anchor="middle">Foto Belum Diunggah</text></svg>';

        return response($svg, 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
