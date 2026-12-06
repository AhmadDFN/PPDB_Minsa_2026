<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Enums\AccountStatus;
use App\Enums\AdmissionPeriodStatus;
use App\Enums\DocumentVerificationStatus;
use App\Enums\RegistrationStatus;
use App\Models\AdmissionPeriod;
use App\Models\AdmissionPeriodProgram;
use App\Models\Applicant;
use App\Models\DocumentRequirement;
use App\Models\Program;
use App\Models\Registration;
use App\Models\RegistrationDocument;
use App\Models\RegistrationLog;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MySqlApprovalConcurrencyTest extends TestCase
{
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

        $this->seed(RoleAndPermissionSeeder::class);
        $this->runId = bin2hex(random_bytes(8));
    }

    private string $runId;

    public function test_concurrent_approval_of_same_registration_only_one_issues_number(): void
    {
        $admin = $this->createAdmin();
        $registration = $this->createSubmittedRegistrationWithApprovedDocs();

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
        $regA = $this->createSubmittedRegistrationWithApprovedDocs();
        $regB = $this->createSubmittedRegistrationWithApprovedDocs();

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

            // Both workers must succeed.
            $successCount = count(array_filter($results, fn ($r) => ($r['success'] ?? false) === true));
            $this->assertSame(2, $successCount, 'Both concurrent approvals of different registrations must succeed.');

            // Distinct registration numbers.
            $numA = $results[0]['registration_number'] ?? null;
            $numB = $results[1]['registration_number'] ?? null;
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

    private function createAdmin(): User
    {
        $user = User::factory()->admin()->create([
            'email' => 'approval-cc-'.$this->runId.'-'.uniqid().'@example.test',
            'account_status' => AccountStatus::ACTIVE,
        ]);
        $user->assignRole('admin_ppdb');

        return $user;
    }

    private function createSubmittedRegistrationWithApprovedDocs(): Registration
    {
        $period = AdmissionPeriod::factory()->create([
            'status' => AdmissionPeriodStatus::ACTIVE,
            'is_active' => false, // avoid unique active constraint across multiple creates
            'start_date' => now()->subDay(),
            'end_date' => now()->addDay(),
            'academic_year' => 2027,
        ]);

        $program = Program::query()->firstOrCreate(['code' => 'REGULER'], ['name' => 'Reguler', 'is_active' => true]);
        $periodProgram = AdmissionPeriodProgram::factory()->create([
            'admission_period_id' => $period->id,
            'program_id' => $program->id,
            'is_active' => true,
        ]);

        $requirement = DocumentRequirement::factory()->create([
            'admission_period_id' => $period->id,
            'program_id' => null,
            'is_required' => true,
        ]);

        $user = User::factory()->applicant()->create([
            'email' => 'approval-reg-'.$this->runId.'-'.uniqid().'@example.test',
            'account_status' => AccountStatus::ACTIVE,
            'phone_verified_at' => now(),
        ]);
        $applicant = Applicant::factory()->for($user)->create();

        $registration = Registration::factory()->create([
            'applicant_id' => $applicant->id,
            'admission_period_id' => $period->id,
            'admission_period_program_id' => $periodProgram->id,
            'status' => RegistrationStatus::SUBMITTED,
            'submitted_at' => now(),
            'registration_number' => null,
            'verified_at' => null,
            'verified_by' => null,
            'queue_sequence' => null,
        ]);

        RegistrationDocument::factory()->create([
            'registration_id' => $registration->id,
            'document_requirement_id' => $requirement->id,
            'verification_status' => DocumentVerificationStatus::APPROVED,
            'verified_at' => now(),
        ]);

        return $registration;
    }

    private function workerEnv(): array
    {
        return [
            'APP_ENV' => 'testing',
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

    private function approvalWorkerScript(int $registrationId, int $adminId, string $dir, int $index): string
    {
        $template = <<<'PHP'
require __AUTOLOAD__;
$app = require __BOOTSTRAP__;
$app->make(__KERNEL__::class)->bootstrap();
config(['database.default' => 'mysql_test']);
$registrationId = __REG_ID__;
$adminId = __ADMIN_ID__;
$dir = __DIR__;
$index = __INDEX__;
file_put_contents($dir.DIRECTORY_SEPARATOR.'ready-'.$index, 'ready');
while (!file_exists($dir.DIRECTORY_SEPARATOR.'release')) { usleep(20000); }
try {
    $registration = App\Models\Registration::findOrFail($registrationId);
    $admin = App\Models\User::findOrFail($adminId);
    $result = app(App\Actions\Registration\ApproveAndAssignQueueNumberAction::class)->execute($registration, $admin);
    echo json_encode([
        'success' => true,
        'registration_number' => $result->registration_number,
        'verified_at' => $result->verified_at?->toIso8601String(),
    ], JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_THROW_ON_ERROR);
}
PHP;

        return str_replace(
            ['__AUTOLOAD__', '__BOOTSTRAP__', '__KERNEL__', '__REG_ID__', '__ADMIN_ID__', '__DIR__', '__INDEX__'],
            [
                var_export(base_path('vendor/autoload.php'), true),
                var_export(base_path('bootstrap/app.php'), true),
                var_export(Kernel::class, true),
                (string) $registrationId,
                (string) $adminId,
                var_export($dir, true),
                (string) $index,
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
