<?php

declare(strict_types=1);

namespace App\Services\Interview;

use App\Models\AdmissionPeriod;
use App\Models\InterviewAssessmentRevision;
use App\Models\InterviewAssignment;
use App\Models\InterviewSession;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VersionedInterviewRecapService
{
    private const STAGES = ['STAGE_1' => 1, 'STAGE_2' => 2, 'STAGE_3' => 3];

    public function __construct(private readonly InterviewScoringService $scoring) {}

    public function applies(AdmissionPeriod $period): bool
    {
        return InterviewAssignment::query()->whereHas('stage', fn ($q) => $q->where('admission_period_id', $period->id))->exists()
            || InterviewAssessmentRevision::query()->whereIn('interview_session_id', InterviewSession::query()->whereHas('stage', fn ($q) => $q->where('admission_period_id', $period->id))->select('id'))->exists();
    }

    private function query(AdmissionPeriod $period, array $filters): Builder
    {
        $query = Registration::query()->where('admission_period_id', $period->id)
            ->whereNotNull('verified_at')->whereNotNull('registration_number')
            ->whereHas('admissionPeriodProgram.program', fn ($q) => $q->whereIn('code', ['REGULER', 'UNGGULAN']))
            ->with(['applicant:id,full_name', 'admissionPeriodProgram.program', 'interviewBatch', 'psychologyBatch',
                'interviewSessions.stage', 'interviewSessions.latestAssessment', 'interviewSessions.scores.criterion']);
        if (! empty($filters['batch_id'])) {
            $query->where(fn ($q) => $q->where('interview_batch_id', $filters['batch_id'])->orWhere('psychology_batch_id', $filters['batch_id']));
        }
        if (! empty($filters['program_id'])) {
            $query->whereHas('admissionPeriodProgram', fn ($q) => $q->where('program_id', $filters['program_id']));
        }
        if (trim((string) ($filters['search'] ?? '')) !== '') {
            $term = trim($filters['search']);
            $query->where(fn ($q) => $q->where('registration_number', 'like', '%'.$term.'%')
                ->orWhereHas('applicant', fn ($a) => $a->where('full_name', 'like', '%'.$term.'%')));
        }
        $completion = $filters['completion_status'] ?? 'all';
        if ($completion === 'completed' || $completion === 'incomplete') {
            $this->completion($query, $period, $completion === 'completed');
        }

        return $query->orderBy('queue_sequence')->orderBy('registrations.id');
    }

    private function finalStage(Builder $query, AdmissionPeriod $period, string $code, int $order, bool $required): void
    {
        $condition = fn ($session) => $session->where('status', 'COMPLETED')
            ->whereHas('stage', fn ($stage) => $stage->where('admission_period_id', $period->id)->where('code', $code)->where('stage_order', $order))
            ->whereHas('latestAssessment', fn ($revision) => $revision->where('status', 'final')
                ->whereColumn('interview_assessment_revisions.data_revision', 'registrations.data_revision')
                ->whereColumn('interview_assessment_revisions.schedule_revision', '<=', 'registrations.schedule_revision')
                ->whereColumn('interview_assessment_revisions.schedule_revision', '>=', $order === 3 ? 'registrations.schedule_revision' : 'registrations.common_schedule_revision'));
        if ($required) {
            $query->whereHas('interviewSessions', $condition);
        } else {
            $query->orWhereDoesntHave('interviewSessions', $condition);
        }
    }

    private function completion(Builder $query, AdmissionPeriod $period, bool $complete): void
    {
        $query->where(function ($outer) use ($period, $complete): void {
            foreach (['REGULER', 'UNGGULAN'] as $program) {
                $outer->orWhere(function ($group) use ($period, $complete, $program): void {
                    $group->whereHas('admissionPeriodProgram.program', fn ($q) => $q->where('code', $program));
                    $group->where(function ($stages) use ($period, $complete, $program): void {
                        foreach (self::STAGES as $code => $order) {
                            if ($order !== 3 || $program === 'UNGGULAN') {
                                $this->finalStage($stages, $period, $code, $order, $complete);
                            }
                        }
                    });
                });
            }
        });
    }

    private function stage(Registration $registration, string $code, int $order): array
    {
        $base = ['status' => 'not_started', 'session_id' => null, 'revision' => null, 'rubric_version' => null,
            'values' => [], 'notes' => null, 'total' => null, 'legacy' => null];
        if ($code === 'STAGE_3' && $registration->admissionPeriodProgram->program->code !== 'UNGGULAN') {
            return array_replace($base, ['status' => 'not_required']);
        }
        $session = $registration->interviewSessions->first(fn ($session) => $session->stage
            && (int) $session->stage->admission_period_id === (int) $registration->admission_period_id
            && $session->stage->code === $code && $session->stage->stage_order === $order);
        if (! $session) {
            return $base;
        }
        $base['session_id'] = $session->id;
        $row = $session->latestAssessment;
        if (! $row) {
            if ($session->status === 'COMPLETED' || $session->scores->isNotEmpty() || $session->notes !== null || $session->total_score !== null) {
                return array_replace($base, ['status' => 'legacy_review', 'legacy' => [
                    'values' => $session->scores->map(fn ($score) => ['criterion_id' => $score->interview_criterion_id,
                        'criterion' => $score->criterion?->title, 'score' => $score->score])->values()->all(),
                    'total' => $session->total_score, 'notes' => $session->notes,
                ]]);
            }

            return array_replace($base, ['status' => 'in_progress']);
        }
        $current = $row->data_revision === $registration->data_revision && $row->schedule_revision <= $registration->schedule_revision
            && $row->schedule_revision >= ($order === 3 ? $registration->schedule_revision : $registration->common_schedule_revision);
        $status = ! $current ? 'revision_review' : ($row->status === 'final' && $session->status === 'COMPLETED' ? 'final' : 'draft');

        return array_replace($base, ['status' => $status, 'revision' => $row->revision,
            'rubric_version' => $row->rubric_version, 'values' => $row->values, 'notes' => $row->notes, 'total' => $row->total]);
    }

    private function projection(Registration $registration): array
    {
        $stages = [];
        foreach (self::STAGES as $code => $order) {
            $stages[$code] = $this->stage($registration, $code, $order);
        }

        return ['registration_id' => $registration->id, 'number' => $registration->registration_number,
            'name' => $registration->applicant?->full_name, 'program' => $registration->admissionPeriodProgram->program->code,
            'common_batch' => $registration->interviewBatch?->title, 'psychology_batch' => $registration->psychologyBatch?->title,
            'stages' => $stages];
    }

    public function page(User $actor, AdmissionPeriod $period, array $filters, int $perPage = 20): array
    {
        $this->scoring->authorizeManager($actor, 'view_interview_recaps');

        return $this->query($period, $filters)->paginate($perPage)->withQueryString()
            ->through(fn (Registration $registration) => $this->projection($registration))->toArray();
    }

    private function csvCell(mixed $value): string
    {
        $text = (string) ($value ?? '');

        return preg_match('/^[\s\p{Cf}]*[=+\-@]|^[\t\r\n]/u', $text) ? "'".$text : $text;
    }

    public function export(User $actor, AdmissionPeriod $period, array $filters): StreamedResponse
    {
        $this->scoring->authorizeManager($actor, 'view_interview_recaps');

        return response()->streamDownload(function () use ($actor, $period, $filters): void {
            $this->scoring->authorizeManager($actor, 'view_interview_recaps');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Nomor Resmi', 'Nama', 'Program', 'Batch Umum', 'Batch Psikologi', 'Tahap', 'Status', 'Revisi',
                'Versi Skala', 'Jilid', 'Membaca', 'Menulis', 'Berhitung', 'Kecerdasan', 'Kesiapan', 'Total', 'Catatan', 'Histori Legacy (JSON)'], ',', '"', '');
            foreach ($this->query($period, $filters)->lazy(100) as $registration) {
                $item = $this->projection($registration);
                foreach ($item['stages'] as $code => $stage) {
                    $values = $stage['values'];
                    $row = [$item['number'], $item['name'], $item['program'], $item['common_batch'], $item['psychology_batch'],
                        $code, $stage['status'], $stage['revision'], $stage['rubric_version'], $values['jilid'] ?? null,
                        $values['membaca'] ?? null, $values['menulis'] ?? null, $values['berhitung'] ?? null,
                        $values['kecerdasan'] ?? null, $values['kesiapan'] ?? null, $stage['total'], $stage['notes'],
                        $stage['legacy'] === null ? null : json_encode($stage['legacy'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)];
                    fputcsv($out, array_map(fn ($value) => $this->csvCell($value), $row), ',', '"', '');
                }
            }
            fclose($out);
        }, 'rekap-wawancara-versi-'.now()->format('Ymd-His').'.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
