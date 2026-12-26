<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\AdmissionPeriodStatus;
use App\Enums\RegistrationStatus;
use App\Http\Controllers\Controller;
use App\Models\AdmissionPeriod;
use App\Models\Registration;
use App\Models\RegistrationLog;
use App\Services\Registration\VerificationQueueService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function __construct(private readonly VerificationQueueService $queue) {}

    /**
     * Display the administrative dashboard with real PPDB metrics.
     */
    public function index(Request $request): View
    {
        return $this->adminDashboard();
    }

    /**
     * Display the operational dashboard for PPDB committee administrators.
     */
    private function adminDashboard(): View
    {
        /** @var AdmissionPeriod|null $activePeriod */
        $activePeriod = AdmissionPeriod::query()
            ->where('is_active', true)
            ->where('status', AdmissionPeriodStatus::ACTIVE->value)
            ->with(['periodPrograms.program'])
            ->first();

        $stats = [
            'total' => 0,
            'submitted' => 0,
            'draft' => 0,
            'reguler' => 0,
            'unggulan' => 0,
            'undangan' => 0,
            'umum' => 0,
        ];
        $work = ['ready' => 0, 'correction' => 0, 'blocked' => 0, 'completed' => 0];
        $nextReviews = collect();

        $latestSubmissions = collect();
        $periodTimeInfo = null;

        if ($activePeriod) {
            $periodId = $activePeriod->id;

            // Aggregation 1: Status counts for active period
            $statusCounts = Registration::query()
                ->where('admission_period_id', $periodId)
                ->selectRaw('
                    COUNT(*) as total,
                    SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as submitted,
                    SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as draft,
                    SUM(CASE WHEN pathway = \'prestasi\' THEN 1 ELSE 0 END) as undangan
                ', [RegistrationStatus::SUBMITTED->value, RegistrationStatus::DRAFT->value])
                ->first();

            $stats['total'] = (int) ($statusCounts->total ?? 0);
            $stats['submitted'] = (int) ($statusCounts->submitted ?? 0);
            $stats['draft'] = (int) ($statusCounts->draft ?? 0);
            $stats['undangan'] = (int) ($statusCounts->undangan ?? 0);
            $stats['umum'] = $stats['total'] - $stats['undangan'];

            [$work, $nextReviews] = $this->workQueue($activePeriod, $stats['submitted']);

            // Aggregation 2: Program breakdown for active period
            $programCounts = Registration::query()
                ->where('registrations.admission_period_id', $periodId)
                ->leftJoin('admission_period_programs', 'registrations.admission_period_program_id', '=', 'admission_period_programs.id')
                ->leftJoin('programs', 'admission_period_programs.program_id', '=', 'programs.id')
                ->selectRaw("
                    SUM(CASE WHEN UPPER(programs.code) = 'REGULER' THEN 1 ELSE 0 END) as reguler_count,
                    SUM(CASE WHEN UPPER(programs.code) = 'UNGGULAN' THEN 1 ELSE 0 END) as unggulan_count
                ")
                ->first();

            $stats['reguler'] = (int) ($programCounts->reguler_count ?? 0);
            $stats['unggulan'] = (int) ($programCounts->unggulan_count ?? 0);

            // Latest 5 officially submitted registrations for active period
            $latestSubmissions = Registration::query()
                ->where('admission_period_id', $periodId)
                ->where('status', RegistrationStatus::SUBMITTED)
                ->with([
                    'applicant:id,user_id,full_name',
                    'applicant.user:id,phone',
                    'admissionPeriodProgram.program:id,name,code',
                ])
                ->orderByDesc('submitted_at')
                ->orderByDesc('id')
                ->limit(5)
                ->get();

            // Calculate period time info in Asia/Jakarta
            $now = Carbon::now('Asia/Jakarta');
            $start = $activePeriod->start_date ? Carbon::parse($activePeriod->start_date)->setTimezone('Asia/Jakarta') : null;
            $end = $activePeriod->end_date ? Carbon::parse($activePeriod->end_date)->setTimezone('Asia/Jakarta') : null;

            $timeStatus = 'open';
            $countdownText = 'Pendaftaran Sedang Berlangsung';

            if ($start && $now->lt($start)) {
                $timeStatus = 'upcoming';
                $diffDays = (int) $now->diffInDays($start, false);
                $countdownText = $diffDays > 0
                    ? "Pendaftaran dimulai dalam {$diffDays} hari"
                    : 'Pendaftaran segera dimulai hari ini';
            } elseif ($end && $now->gt($end)) {
                $timeStatus = 'ended';
                $countdownText = 'Masa pendaftaran telah berakhir';
            } elseif ($end) {
                $timeStatus = 'open';
                $diffDays = (int) $now->diffInDays($end, false);
                $diffHours = (int) $now->diffInHours($end, false) % 24;

                if ($diffDays > 0) {
                    $countdownText = "Sisa waktu: {$diffDays} hari".($diffHours > 0 ? " {$diffHours} jam" : '');
                } else {
                    $diffTotalHours = (int) $now->diffInHours($end, false);
                    $diffMins = (int) $now->diffInMinutes($end, false) % 60;
                    $countdownText = $diffTotalHours > 0
                        ? "Sisa waktu: {$diffTotalHours} jam {$diffMins} menit"
                        : "Sisa waktu: {$diffMins} menit lagi";
                }
            }

            $periodTimeInfo = [
                'start_formatted' => $start ? $start->translatedFormat('d F Y, H:i').' WIB' : '-',
                'end_formatted' => $end ? $end->translatedFormat('d F Y, H:i').' WIB' : '-',
                'time_status' => $timeStatus,
                'countdown_text' => $countdownText,
            ];
        } else {
            // When no active period, show overall latest submitted registrations
            $latestSubmissions = Registration::query()
                ->where('status', RegistrationStatus::SUBMITTED)
                ->with([
                    'applicant:id,user_id,full_name',
                    'applicant.user:id,phone',
                    'admissionPeriodProgram.program:id,name,code',
                ])
                ->orderByDesc('submitted_at')
                ->orderByDesc('id')
                ->limit(5)
                ->get();
        }

        // Recent audit activity logs (5 latest activities)
        $recentActivities = RegistrationLog::query()
            // Every autosaved form section writes one of these and would push out the events staff care about.
            ->where('action', '!=', 'updated_draft')
            ->with(['user:id,name', 'registration.applicant:id,full_name', 'registration:id,applicant_id,registration_number'])
            ->latest('id')
            ->limit(5)
            ->get();

        return view('admin.dashboard', [
            'activePeriod' => $activePeriod,
            'stats' => $stats,
            'work' => $work,
            'nextReviews' => $nextReviews,
            'latestSubmissions' => $latestSubmissions,
            'recentActivities' => $recentActivities,
            'periodTimeInfo' => $periodTimeInfo,
            'submissionTrend' => $this->submissionTrend($activePeriod),
        ]);
    }

    /**
     * Count submitted registrations by the same state the verification page shows,
     * plus the next five to review in the order the queue enforces.
     *
     * @return array{0: array{ready: int, correction: int, blocked: int, completed: int}, 1: Collection<int, Registration>}
     */
    private function workQueue(AdmissionPeriod $period, int $submitted): array
    {
        // Untouched approved registrations are always "completed", so only the rest need the exact check.
        $open = Registration::query()->submitted()
            ->where('admission_period_id', $period->id)
            ->where(fn (Builder $query) => $query
                ->whereNull('verified_at')
                ->orWhereNotNull('review_returned_at')
                ->orWhereColumn('submitted_data_revision', '!=', 'data_revision')
                ->orWhereHas('reopenWindows', fn (Builder $window) => $window->whereNull('closed_at')->where('expires_at', '>', now())))
            ->with(['applicant.user', 'admissionPeriod', 'admissionPeriodProgram.program', 'documents.requirement']);

        $byState = $this->queue->orderByReadyTime($open)->get()
            ->groupBy(fn (Registration $registration): string => $this->queue->state($registration));
        $count = fn (string $state): int => $byState->get($state, collect())->count();

        return [
            [
                'ready' => $count('ready'),
                'correction' => $count('correction'),
                'blocked' => $count('blocked'),
                'completed' => $submitted - $count('ready') - $count('correction') - $count('blocked'),
            ],
            $byState->get('ready', collect())->take(5),
        ];
    }

    /**
     * Return a seven-day submitted-registration trend for the active period.
     * Dates without submissions are included to keep the chart honest and stable.
     *
     * @return array<int, array{date: string, label: string, count: int}>
     */
    private function submissionTrend(?AdmissionPeriod $activePeriod): array
    {
        $today = Carbon::now('Asia/Jakarta')->startOfDay();
        $start = $today->copy()->subDays(6);

        $query = Registration::query()
            ->where('status', RegistrationStatus::SUBMITTED->value)
            ->whereBetween('submitted_at', [$start, $today->copy()->endOfDay()]);

        if ($activePeriod) {
            $query->where('admission_period_id', $activePeriod->id);
        } else {
            $query->whereRaw('1 = 0');
        }

        $counts = $query
            ->selectRaw('DATE(submitted_at) as submission_date, COUNT(*) as total')
            ->groupByRaw('DATE(submitted_at)')
            ->pluck('total', 'submission_date');

        return collect(range(0, 6))->map(function (int $offset) use ($start, $counts): array {
            $date = $start->copy()->addDays($offset);
            $key = $date->toDateString();

            return [
                'date' => $key,
                'label' => $date->translatedFormat('d M'),
                'count' => (int) ($counts[$key] ?? 0),
            ];
        })->all();
    }
}
