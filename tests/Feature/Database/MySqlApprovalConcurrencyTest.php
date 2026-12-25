<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Actions\Registration\ApproveAndAssignQueueNumberAction;
use App\Enums\AccountStatus;
use App\Enums\DocumentVerificationStatus;
use App\Models\AdmissionPeriod;
use App\Models\InterviewBatch;
use App\Models\InterviewRescheduleRequest;
use App\Models\Registration;
use App\Models\RegistrationLog;
use App\Models\RegistrationReviewLease;
use App\Models\User;
use App\Services\Document\DocumentRequirementService;
use App\Services\Interview\InterviewScheduleService;
use App\Services\Registration\RegistrationNumberGeneratorService;
use App\Services\Registration\RegistrationReviewLeaseService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Support\P07ReadyRegistration;
use Tests\TestCase;

class MySqlApprovalConcurrencyTest extends TestCase
{
    use P07ReadyRegistration;

    private const TEST_DATABASE = 'ppdb_minsatama_cc_concurrency_test';

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('APPROVAL_MYSQL_CONCURRENCY') !== '1') {
            $this->markTestSkipped('Approval MySQL concurrency tests require APPROVAL_MYSQL_CONCURRENCY=1.');
        }

        config(['database.default' => 'mysql_test']);
        DB::purge('mysql_test');

        $database = (string) config('database.connections.mysql_test.database');
        if ($database !== self::TEST_DATABASE) {
            $this->fail('Refusing to run approval concurrency tests against an unexpected database.');
        }

        $lab = getenv('PPDBM_LAB_DATADIR');
        if (! $lab || ! is_dir($lab)) {
            $this->markTestSkipped('Requires owned disposable lab.');
        }
        $identity = DB::selectOne('SELECT @@datadir AS datadir, @@port AS port, DATABASE() AS db');
        $this->assertSame(realpath($lab), realpath($identity->datadir));
        $this->assertSame(self::TEST_DATABASE, $identity->db);
        $this->assertSame((string) getenv('DB_TEST_PORT'), (string) $identity->port);
        $this->assertSame('array', config('ppdb.otp.delivery_driver'));
        config(['filesystems.disks.ppdb_private.root' => dirname($lab).DIRECTORY_SEPARATOR.'private']);
        $this->seed(RoleAndPermissionSeeder::class);
        $this->runId = bin2hex(random_bytes(8));
    }

    private string $runId;

    public function test_concurrent_approval_of_same_registration_only_one_issues_number(): void
    {
        $admin = $this->createAdmin();
        $registration = $this->createSubmittedRegistrationWithApprovedDocs($admin);

        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ppdb-approval-same-'.$this->runId;
        mkdir($dir);

        try {
            $processes = [];
            for ($i = 0; $i < 2; $i++) {
                $process = new Process([
                    PHP_BINARY, '-r', $this->approvalWorkerScript($registration->id, $admin->id, $dir, $i),
                ], base_path());
                $process->setEnv($this->workerEnv());
                $process->setTimeout(30);
                $process->start();
                $processes[] = $process;
            }

            $this->waitForFiles($dir, 'ready', 2);
            touch($dir.DIRECTORY_SEPARATOR.'release');

            $results = [];
            foreach ($processes as $p) {
                $p->wait();
                $out = json_decode(trim($p->getOutput()), true);
                $results[] = $out;
            }

            // Both workers return success (idempotent for the loser), but only one issues the number.
            $successCount = count(array_filter($results, fn ($r) => ($r['success'] ?? false) === true));
            $this->assertSame(2, $successCount, 'Both workers must return success (idempotent for already-verified).');

            // Exactly one audit log entry — only the winner creates it.
            $auditCount = RegistrationLog::query()
                ->where('registration_id', $registration->id)
                ->where('action', 'verified_and_queued')
                ->count();
            $this->assertSame(1, $auditCount, 'Exactly one audit log entry must exist for concurrent same-registration approval.');

            // Registration number is set and stable.
            $reg = $registration->fresh();
            $this->assertNotNull($reg->registration_number, 'Registration number must be set.');
            $this->assertNotNull($reg->verified_at, 'Verified_at must be set.');
            $this->assertSame($reg->registration_number, $results[0]['registration_number'] ?? null);
            $this->assertSame($results[0]['registration_number'] ?? null, $results[1]['registration_number'] ?? null, 'Both workers must return the same registration number.');
        } finally {
            $this->cleanupDir($dir);
        }
    }

    public function test_concurrent_approval_of_different_registrations_distinct_numbers(): void
    {
        $admin = $this->createAdmin();
        $regA = $this->createSubmittedRegistrationWithApprovedDocs($admin);
        $regB = $this->createSubmittedRegistrationWithApprovedDocs($admin);

        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ppdb-approval-diff-'.$this->runId;
        mkdir($dir);

        try {
            $processes = [];
            foreach ([$regA->id, $regB->id] as $i => $regId) {
                $process = new Process([
                    PHP_BINARY, '-r', $this->approvalWorkerScript($regId, $admin->id, $dir, $i),
                ], base_path());
                $process->setEnv($this->workerEnv());
                $process->setTimeout(30);
                $process->start();
                $processes[] = $process;
            }

            $this->waitForFiles($dir, 'ready', 2);
            touch($dir.DIRECTORY_SEPARATOR.'release');

            $results = [];
            foreach ($processes as $p) {
                $p->wait();
                $out = json_decode(trim($p->getOutput()), true);
                $results[] = $out;
            }

            // The older ready registration must succeed. If the later one attempted first,
            // FIFO rejects it; retry under its still-valid generation.
            $this->assertTrue($results[0]['success'] ?? false, 'Oldest ready registration must succeed.');
            if (! ($results[1]['success'] ?? false)) {
                $this->assertSame('fifo_or_validation', $results[1]['error'] ?? null);
                $this->assertNull($regB->fresh()->registration_number);
                app(ApproveAndAssignQueueNumberAction::class)->execute($regB, $admin, null, null, 1);
            }

            // Distinct registration numbers and correct FIFO order, even on simultaneous requests.
            $numA = $regA->fresh()->registration_number;
            $numB = $regB->fresh()->registration_number;
            $this->assertLessThan((int) $numB, (int) $numA);
            $this->assertNotNull($numA, 'Registration A must have a number.');
            $this->assertNotNull($numB, 'Registration B must have a number.');
            $this->assertNotSame($numA, $numB, 'Registration numbers must be distinct.');

            // Both numbers match YYNNNN format (6 digits).
            $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $numA, "Number A must be 6 digits: {$numA}");
            $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $numB, "Number B must be 6 digits: {$numB}");

            // Two audit log entries.
            $auditCount = RegistrationLog::query()
                ->whereIn('registration_id', [$regA->id, $regB->id])
                ->where('action', 'verified_and_queued')
                ->count();
            $this->assertSame(2, $auditCount, 'Two audit log entries must exist for concurrent different-registration approvals.');
        } finally {
            $this->cleanupDir($dir);
        }
    }

    public function test_approval_retries_concurrency_error_without_consuming_extra_number(): void
    {
        $admin = $this->createAdmin();
        $registration = $this->createSubmittedRegistrationWithApprovedDocs($admin);
        $generator = new class extends RegistrationNumberGeneratorService
        {
            public int $calls = 0;

            public ?string $firstNumber = null;

            public function generateQueueNumber(AdmissionPeriod $period, string $pathway): array
            {
                $result = parent::generateQueueNumber($period, $pathway);
                $this->calls++;
                if ($this->calls === 1) {
                    $this->firstNumber = $result['registration_number'];

                    throw new \PDOException('Synthetic concurrency failure after allocation', 40001);
                }

                return $result;
            }
        };

        $action = new ApproveAndAssignQueueNumberAction($generator, app(DocumentRequirementService::class));
        $approved = $action->execute($registration, $admin, null, null, 1);
        $this->assertSame(2, $generator->calls);
        $this->assertSame($generator->firstNumber, $approved->registration_number);
        $this->assertSame(1, RegistrationLog::query()
            ->where('registration_id', $registration->id)
            ->where('action', 'verified_and_queued')->count());
        $this->assertSame($approved->registration_number, $registration->fresh()->registration_number);
    }

    public function test_concurrent_lease_acquisition_has_one_owner(): void
    {
        $first = $this->createAdmin();
        $second = $this->createAdmin();
        $registration = $this->readyRegistration();
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ppdb-lease-'.$this->runId;
        mkdir($dir);
        $processes = [];
        try {
            foreach ([$first, $second] as $i => $actor) {
                $process = new Process([
                    PHP_BINARY, '-r', $this->approvalWorkerScript($registration->id, $actor->id, $dir, $i, true),
                ], base_path(), $this->workerEnv(), null, 30);
                $process->start();
                $processes[] = $process;
            }
            $this->waitForFiles($dir, 'ready', 2);
            touch($dir.DIRECTORY_SEPARATOR.'release');
            $results = [];
            foreach ($processes as $process) {
                $this->assertSame(0, $process->wait());
                $results[] = json_decode(trim($process->getOutput()), true);
            }
            $this->assertSame(1, count(array_filter($results, fn ($result) => ($result['success'] ?? false) === true)));
            $this->assertSame(1, count(array_filter($results, fn ($result) => ($result['error'] ?? null) === 'Symfony\\Component\\HttpKernel\\Exception\\ConflictHttpException')));
            $lease = RegistrationReviewLease::query()->where('registration_id', $registration->id)->sole();
            $this->assertSame(1, $lease->generation);
            $winner = ($results[0]['success'] ?? false) ? $first : $second;
            $this->assertSame($winner->id, $lease->owner_user_id);
            // Complete this synthetic registration before the next FIFO scenario.
            $registration->documents()->update(['verification_status' => DocumentVerificationStatus::APPROVED, 'verified_at' => now()]);
            app(ApproveAndAssignQueueNumberAction::class)->execute($registration, $winner, null, null, $lease->generation);
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
            $this->cleanupDir($dir);
        }
    }

    public function test_concurrent_submit_and_edit_cannot_change_reviewed_snapshot_during_approval(): void
    {
        $admin = $this->createAdmin();
        $registration = $this->createSubmittedRegistrationWithApprovedDocs($admin);
        $registration->refresh();
        $revision = $registration->data_revision;
        $submittedAt = $registration->submitted_at->toDateTimeString();
        $snapshotCount = $registration->submissionSnapshots()->count();
        $name = $registration->applicant->full_name;
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ppdb-approval-edit-'.$this->runId;
        mkdir($dir);
        $processes = [];
        try {
            foreach (['approve', 'submit', 'edit'] as $i => $mode) {
                $process = new Process([
                    PHP_BINARY, '-r', $this->approvalWorkerScript($registration->id, $admin->id, $dir, $i, false, $mode),
                ], base_path(), $this->workerEnv(), null, 30);
                $process->start();
                $processes[] = $process;
            }
            $this->waitForFiles($dir, 'ready', 3);
            touch($dir.DIRECTORY_SEPARATOR.'release');
            $results = [];
            foreach ($processes as $process) {
                $this->assertSame(0, $process->wait());
                $results[] = json_decode(trim($process->getOutput()), true);
            }
            $this->assertTrue($results[0]['success'] ?? false, 'Approval worker: '.($results[0]['error'] ?? 'unknown'));
            $this->assertTrue($results[1]['success'] ?? false, 'Submit worker: '.($results[1]['error'] ?? 'unknown'));
            $this->assertFalse($results[2]['success'] ?? true);
            $this->assertSame('fifo_or_validation', $results[2]['error'] ?? null);
            $registration->refresh();
            $this->assertNotNull($registration->registration_number);
            $this->assertSame($revision, $registration->data_revision);
            $this->assertSame($submittedAt, $registration->submitted_at->toDateTimeString());
            $this->assertSame($snapshotCount, $registration->submissionSnapshots()->count());
            $this->assertSame($name, $registration->applicant->full_name);
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
            $this->cleanupDir($dir);
        }
    }

    public function test_p08_actual_last_slot_and_swap_contention(): void
    {
        $admin = $this->createAdmin();
        $a = $this->createSubmittedRegistrationWithApprovedDocs($admin);
        $b = $this->createSubmittedRegistrationWithApprovedDocs($admin);
        $a = app(ApproveAndAssignQueueNumberAction::class)->execute($a, $admin, null, null, 1);
        $b = app(ApproveAndAssignQueueNumberAction::class)->execute($b, $admin, null, null, 1);
        $first = InterviewBatch::factory()->create(['admission_period_id' => $a->admission_period_id, 'batch_number' => 101, 'title' => 'Synthetic last slot', 'sequence_start' => 9000, 'sequence_end' => 9000, 'quota' => 1, 'reserved_slots' => 1, 'schedule_kind' => 'common', 'interview_date' => now()->addDays(10)->toDateString()]);
        $second = InterviewBatch::factory()->create(['admission_period_id' => $a->admission_period_id, 'batch_number' => 102, 'title' => 'Synthetic alternate', 'sequence_start' => 9001, 'sequence_end' => 9001, 'quota' => 1, 'reserved_slots' => 0, 'schedule_kind' => 'common', 'interview_date' => now()->addDays(11)->toDateString()]);
        $jobs = [[$a->id, $a->schedule_revision], [$b->id, $b->schedule_revision]];
        $results = $this->runScheduleWorkers($admin, $jobs, 'assign', $first->id);
        $this->assertSame(1, count(array_filter($results, fn ($r) => ($r['success'] ?? false) === true)));
        $this->assertSame(1, count(array_filter($results, fn ($r) => ($r['error'] ?? null) === 'fifo_or_validation')));
        $this->assertSame(1, $first->assignedCount());
        $a->refresh();
        $b->refresh();
        $winner = $a->interview_batch_id === $first->id ? $a : $b;
        $loser = $winner->id === $a->id ? $b : $a;
        $service = app(InterviewScheduleService::class);
        $service->assign($loser, $admin, 'common', $second->id, $loser->schedule_revision, 'Synthetic alternate');
        $loser->refresh();
        // Both workers submit the same expected revisions; only one swap may succeed.
        $results = $this->runScheduleWorkers($admin, [[$winner->id, $winner->schedule_revision], [$winner->id, $winner->schedule_revision]], 'swap', $loser->id, $loser->schedule_revision);
        $this->assertSame(1, count(array_filter($results, fn ($r) => ($r['success'] ?? false) === true)));
        $this->assertSame(1, count(array_filter($results, fn ($r) => ($r['error'] ?? null) === 'Symfony\Component\HttpKernel\Exception\ConflictHttpException')));
        $this->assertSame($second->id, $winner->fresh()->interview_batch_id);
        $this->assertSame($first->id, $loser->fresh()->interview_batch_id);
        $this->assertSame(1, $first->assignedCount());
        $this->assertSame(1, $second->assignedCount());
        $this->assertSame($a->registration_number, $a->fresh()->registration_number);
        $this->assertSame($b->registration_number, $b->fresh()->registration_number);
    }

    public function test_p08_actual_reschedule_decisions_cannot_overbook_last_slot(): void
    {
        $admin = $this->createAdmin();
        $a = $this->createSubmittedRegistrationWithApprovedDocs($admin);
        $b = $this->createSubmittedRegistrationWithApprovedDocs($admin);
        $c = $this->createSubmittedRegistrationWithApprovedDocs($admin);
        foreach ([$a, $b, $c] as $registration) {
            app(ApproveAndAssignQueueNumberAction::class)->execute($registration, $admin, null, null, 1);
        }
        $a->refresh();
        $b->refresh();
        $c->refresh();
        $source = InterviewBatch::factory()->create(['admission_period_id' => $a->admission_period_id, 'batch_number' => 103, 'title' => 'Synthetic source', 'sequence_start' => 9002, 'sequence_end' => 9002, 'quota' => 2, 'reserved_slots' => 0, 'schedule_kind' => 'common', 'interview_date' => now()->addDays(12)->toDateString()]);
        $target = InterviewBatch::factory()->create(['admission_period_id' => $a->admission_period_id, 'batch_number' => 104, 'title' => 'Synthetic target', 'sequence_start' => 9003, 'sequence_end' => 9003, 'quota' => 2, 'reserved_slots' => 0, 'schedule_kind' => 'common', 'interview_date' => now()->addDays(13)->toDateString()]);
        $service = app(InterviewScheduleService::class);
        foreach ([$a, $b] as $registration) {
            $service->assign($registration, $admin, 'common', $source->id, $registration->schedule_revision, 'Synthetic source');
        }
        $service->assign($c, $admin, 'common', $target->id, $c->schedule_revision, 'Synthetic published target');
        $a->refresh();
        $b->refresh();
        $r1 = $service->requestReschedule($a, $a->applicant->user, 'common', $target->id, $a->schedule_revision, 'Synthetic request A');
        $r2 = $service->requestReschedule($b, $b->applicant->user, 'common', $target->id, $b->schedule_revision, 'Synthetic request B');
        $this->assertSame(2, $source->assignedCount());
        $results = $this->runScheduleWorkers($admin, [[$r1->id, 0], [$r2->id, 0]], 'decide', 0);
        $this->assertSame(1, count(array_filter($results, fn ($r) => ($r['success'] ?? false) === true)));
        $this->assertSame(1, count(array_filter($results, fn ($r) => ($r['error'] ?? null) === 'fifo_or_validation')));
        $this->assertSame(2, $target->assignedCount());
        $this->assertSame(1, $source->assignedCount());
        $this->assertSame(1, InterviewRescheduleRequest::whereIn('id', [$r1->id, $r2->id])->where('status', 'approved')->count());
        $this->assertSame(1, InterviewRescheduleRequest::whereIn('id', [$r1->id, $r2->id])->where('status', 'pending')->count());
    }

    private function runScheduleWorkers(User $admin, array $jobs, string $mode, int $target, int $otherRevision = 0): array
    {
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ppdb-schedule-'.$this->runId.'-'.bin2hex(random_bytes(4));
        mkdir($dir);
        $processes = [];
        try {
            foreach ($jobs as $i => [$id,$revision]) {
                $process = new Process([PHP_BINARY, '-r', $this->approvalWorkerScript($id, $admin->id, $dir, $i, false, $mode, $target, $revision, $otherRevision)], base_path(), $this->workerEnv(), null, 30);
                $process->start();
                $processes[] = $process;
            }
            $this->waitForFiles($dir, 'ready', count($jobs));
            touch($dir.DIRECTORY_SEPARATOR.'release');
            $results = [];
            foreach ($processes as $process) {
                $this->assertSame(0, $process->wait());
                $results[] = json_decode(trim($process->getOutput()), true);
            }

            return $results;
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
            $this->cleanupDir($dir);
        }
    }

    private function createAdmin(): User
    {
        $user = User::factory()->admin()->create([
            'email' => 'approval-cc-'.$this->runId.'-'.uniqid().'@example.test',
            'account_status' => AccountStatus::ACTIVE,
        ]);
        $user->assignRole('admin_ppdb');

        return $user;
    }

    private function createSubmittedRegistrationWithApprovedDocs(User $admin): Registration
    {
        $registration = $this->readyRegistration();
        $registration->documents()->update(['verification_status' => DocumentVerificationStatus::APPROVED, 'verified_at' => now()]);
        app(RegistrationReviewLeaseService::class)->acquire($registration, $admin);

        return $registration;
    }

    private function workerEnv(): array
    {
        return [
            'APP_ENV' => 'testing',
            'PPDBM_LAB_DATADIR' => (string) getenv('PPDBM_LAB_DATADIR'),
            'OTP_DELIVERY_DRIVER' => 'array',
            'OTP_DRIVER' => 'array',
            'APP_KEY' => (string) env('APP_KEY'),
            'NIK_HMAC_KEY' => (string) env('NIK_HMAC_KEY'),
            'OTP_HMAC_KEY' => (string) env('OTP_HMAC_KEY'),
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'DB_CONNECTION' => 'mysql_test',
            'DB_TEST_URL' => '',
            'DB_TEST_HOST' => (string) config('database.connections.mysql_test.host'),
            'DB_TEST_PORT' => (string) config('database.connections.mysql_test.port'),
            'DB_TEST_DATABASE' => self::TEST_DATABASE,
            'DB_TEST_USERNAME' => (string) config('database.connections.mysql_test.username'),
            'DB_TEST_PASSWORD' => (string) config('database.connections.mysql_test.password'),
            'DB_TEST_SOCKET' => (string) config('database.connections.mysql_test.unix_socket'),
        ];
    }

    private function approvalWorkerScript(int $registrationId, int $adminId, string $dir, int $index, bool $leaseOnly = false, string $mode = 'approve', int $target = 0, int $revision = 0, int $otherRevision = 0): string
    {
        $template = <<<'PHP'
require __AUTOLOAD__;
$app = require __BOOTSTRAP__;
$app->make(__KERNEL__::class)->bootstrap();
config(['database.default' => 'mysql_test']);
$lab = getenv('PPDBM_LAB_DATADIR');
$identity = Illuminate\Support\Facades\DB::selectOne('SELECT @@datadir AS datadir, @@port AS port, DATABASE() AS db');
if (!$lab || !is_dir($lab) || realpath($identity->datadir) !== realpath($lab) || (string)$identity->port !== getenv('DB_TEST_PORT') || $identity->db !== getenv('DB_TEST_DATABASE') || config('ppdb.otp.delivery_driver') !== 'array') exit(3);
config(['filesystems.disks.ppdb_private.root' => dirname($lab).DIRECTORY_SEPARATOR.'private']);
$registrationId = __REG_ID__;
$adminId = __ADMIN_ID__;
$dir = __DIR__;
$index = __INDEX__;
file_put_contents($dir.DIRECTORY_SEPARATOR.'ready-'.$index, 'ready');
while (!file_exists($dir.DIRECTORY_SEPARATOR.'release')) { usleep(20000); }
try {
    if (__MODE__ === 'decide') {
        $admin = App\Models\User::findOrFail($adminId);
        app(App\Services\Interview\InterviewScheduleService::class)->decideReschedule(App\Models\InterviewRescheduleRequest::findOrFail($registrationId),$admin,'approve','Synthetic decision');
        echo json_encode(['success'=>true]);
        return;
    }
    $registration = App\Models\Registration::findOrFail($registrationId);
    $admin = App\Models\User::findOrFail($adminId);
    if (__MODE__ === 'assign') {
        app(App\Services\Interview\InterviewScheduleService::class)->assign($registration,$admin,'common',__TARGET__,__REVISION__,'Synthetic last slot');
        echo json_encode(['success'=>true]);
        return;
    }
    if (__MODE__ === 'swap') {
        app(App\Services\Interview\InterviewScheduleService::class)->swap($registration,App\Models\Registration::findOrFail(__TARGET__),$admin,'common',__REVISION__,__OTHER_REVISION__,'Synthetic swap');
        echo json_encode(['success'=>true]);
        return;
    }
    if (__MODE__ === 'submit') {
        $result = app(App\Actions\Registration\SubmitRegistrationAction::class)->execute($registration->applicant->user, 'Synthetic parent', null, null, $registration->id, $registration->data_revision);
        echo json_encode(['success' => true]);
        return;
    }
    if (__MODE__ === 'edit') {
        $applicant = $registration->applicant;
        app(App\Services\Registration\RegistrationEditService::class)->run($applicant, $applicant->user, null, null, function () use ($applicant) {
            $applicant->update(['full_name' => 'Synthetic race edit']);
        });
        echo json_encode(['success' => true]);
        return;
    }
    if (__LEASE_ONLY__) {
        $lease = app(App\Services\Registration\RegistrationReviewLeaseService::class)->acquire($registration, $admin);
        echo json_encode(['success' => true, 'generation' => $lease->generation]);
        return;
    }
    $result = app(App\Actions\Registration\ApproveAndAssignQueueNumberAction::class)->execute($registration, $admin, null, null, 1);
    echo json_encode([
        'success' => true,
        'registration_number' => $result->registration_number,
        'verified_at' => $result->verified_at?->toIso8601String(),
    ], JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'error' => $e instanceof Illuminate\Validation\ValidationException ? 'fifo_or_validation' : get_class($e)], JSON_THROW_ON_ERROR);
}
PHP;

        return str_replace(
            ['__AUTOLOAD__', '__BOOTSTRAP__', '__KERNEL__', '__REG_ID__', '__ADMIN_ID__', '__DIR__', '__INDEX__', '__LEASE_ONLY__', '__MODE__', '__TARGET__', '__REVISION__', '__OTHER_REVISION__'],
            [
                var_export(base_path('vendor/autoload.php'), true),
                var_export(base_path('bootstrap/app.php'), true),
                var_export(Kernel::class, true),
                (string) $registrationId,
                (string) $adminId,
                var_export($dir, true),
                (string) $index,
                $leaseOnly ? 'true' : 'false',
                var_export($mode, true),
                (string) $target,
                (string) $revision,
                (string) $otherRevision,
            ],
            $template
        );
    }

    private function waitForFiles(string $dir, string $prefix, int $count, int $timeout = 15): void
    {
        $deadline = microtime(true) + $timeout;
        while (microtime(true) < $deadline) {
            if (count(glob($dir.DIRECTORY_SEPARATOR.$prefix.'-*') ?: []) >= $count) {
                return;
            }
            usleep(50000);
        }
        $this->fail("Barrier timeout waiting for {$prefix} files.");
    }

    private function cleanupDir(string $dir): void
    {
        foreach (glob($dir.DIRECTORY_SEPARATOR.'*') ?: [] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        if (is_dir($dir)) {
            rmdir($dir);
        }
    }
}
