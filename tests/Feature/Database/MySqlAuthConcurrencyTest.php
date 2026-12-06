<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Enums\AccountStatus;
use App\Enums\AdmissionPeriodStatus;
use App\Enums\OtpPurpose;
use App\Models\AdmissionPeriod;
use App\Models\AdmissionPeriodProgram;
use App\Models\Applicant;
use App\Models\Program;
use App\Models\PtspActivationToken;
use App\Models\User;
use App\Models\UserOtpToken;
use App\Services\Authentication\OtpService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MySqlAuthConcurrencyTest extends TestCase
{
    private const TEST_DATABASE = 'ppdb_minsatama_cc_concurrency_test';

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_MYSQL_CONCURRENCY') !== '1') {
            $this->markTestSkipped('AUTH MySQL concurrency tests require AUTH_MYSQL_CONCURRENCY=1.');
        }

        config(['database.default' => 'mysql_test']);
        DB::purge('mysql_test');

        $database = (string) config('database.connections.mysql_test.database');
        if ($database !== self::TEST_DATABASE) {
            $this->fail('Refusing to run AUTH concurrency tests against an unexpected database.');
        }

        $this->runId = bin2hex(random_bytes(8));
    }

    private string $runId;

    public function test_concurrent_otp_verification_only_one_succeeds(): void
    {
        $user = $this->createTestUser();

        $otpService = app(OtpService::class);
        $result = $otpService->generateAndSend($user, OtpPurpose::ACTIVATION);
        $plainOtp = $result['plain_otp'];

        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ppdb-auth-otp-'.$this->runId;
        mkdir($dir);

        try {
            $processes = [];
            for ($i = 0; $i < 2; $i++) {
                $process = new Process([
                    PHP_BINARY, '-r', $this->otpWorkerScript($user->id, $plainOtp, $dir, $i),
                ], base_path());
                $process->setEnv($this->workerEnv());
                $process->setTimeout(30);
                $process->start();
                $processes[] = $process;
            }

            $this->waitForFiles($dir, 'ready', 2);
            touch($dir.DIRECTORY_SEPARATOR.'release');

            $successCount = 0;
            foreach ($processes as $p) {
                $p->wait();
                $out = json_decode(trim($p->getOutput()), true);
                if (($out['success'] ?? false) === true) {
                    $successCount++;
                }
            }

            $this->assertSame(1, $successCount, 'Exactly one concurrent OTP verification must succeed.');

            $token = UserOtpToken::where('user_id', $user->id)->latest('id')->first();
            $this->assertNotNull($token->verified_at, 'The winning OTP token must be marked verified.');
        } finally {
            $this->cleanupDir($dir);
        }
    }

    public function test_concurrent_ptsp_token_redemption_only_one_succeeds(): void
    {
        $user = $this->createTestUser(AccountStatus::PENDING_ACTIVATION);
        $applicant = $this->createTestApplicant($user);
        $actor = $this->createTestUser(AccountStatus::ACTIVE, 'superadmin');

        $token = bin2hex(random_bytes(32));
        $manualCode = strtoupper(bin2hex(random_bytes(6)));

        PtspActivationToken::create([
            'user_id' => $user->id,
            'issued_by' => $actor->id,
            'token_hash' => hash('sha256', $token),
            'manual_code_hash' => hash('sha256', $manualCode),
            'expires_at' => now()->addMinutes(10),
            'consumed_at' => null,
            'identity_verified_at' => now(),
        ]);

        $password = 'TestPass123!';

        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ppdb-auth-ptsp-'.$this->runId;
        mkdir($dir);

        try {
            $processes = [];
            for ($i = 0; $i < 2; $i++) {
                $process = new Process([
                    PHP_BINARY, '-r', $this->ptspWorkerScript($token, $password, $dir, $i),
                ], base_path());
                $process->setEnv($this->workerEnv());
                $process->setTimeout(30);
                $process->start();
                $processes[] = $process;
            }

            $this->waitForFiles($dir, 'ready', 2);
            touch($dir.DIRECTORY_SEPARATOR.'release');

            $successCount = 0;
            foreach ($processes as $p) {
                $p->wait();
                $out = json_decode(trim($p->getOutput()), true);
                if (($out['success'] ?? false) === true) {
                    $successCount++;
                }
            }

            $this->assertSame(1, $successCount, 'Exactly one concurrent PTSP token redemption must succeed.');

            $consumed = PtspActivationToken::where('token_hash', hash('sha256', $token))->value('consumed_at');
            $this->assertNotNull($consumed, 'The PTSP token must be marked consumed.');
        } finally {
            $this->cleanupDir($dir);
        }
    }

    private function createTestUser(AccountStatus $status = AccountStatus::ACTIVE, string $role = 'applicant'): User
    {
        $user = User::factory()->{$role === 'applicant' ? 'applicant' : 'admin'}()->create([
            'email' => 'auth-cc-'.$this->runId.'-'.uniqid().'@example.test',
            'account_status' => $status,
            'phone_verified_at' => $status === AccountStatus::ACTIVE ? now() : null,
        ]);

        if ($role !== 'applicant') {
            $user->assignRole($role);
        }

        return $user;
    }

    private function createTestApplicant(User $user): Applicant
    {
        $period = AdmissionPeriod::factory()->create([
            'status' => AdmissionPeriodStatus::ACTIVE,
            'is_active' => true,
            'start_date' => now()->subDay(),
            'end_date' => now()->addDay(),
        ]);

        $program = Program::query()->firstOrCreate(['code' => 'REGULER'], ['name' => 'Reguler', 'is_active' => true]);
        $periodProgram = AdmissionPeriodProgram::factory()->create([
            'admission_period_id' => $period->id,
            'program_id' => $program->id,
            'is_active' => true,
        ]);

        return Applicant::factory()->for($user)->create();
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

    private function otpWorkerScript(int $userId, string $plainOtp, string $dir, int $index): string
    {
        $template = <<<'PHP'
require __AUTOLOAD__;
$app = require __BOOTSTRAP__;
$app->make(__KERNEL__::class)->bootstrap();
config(['database.default' => 'mysql_test']);
$userId = __USER_ID__;
$plainOtp = __OTP__;
$dir = __DIR__;
$index = __INDEX__;
file_put_contents($dir.DIRECTORY_SEPARATOR.'ready-'.$index, 'ready');
while (!file_exists($dir.DIRECTORY_SEPARATOR.'release')) { usleep(20000); }
try {
    $user = App\Models\User::findOrFail($userId);
    $result = app(App\Services\Authentication\OtpService::class)->verify($user, App\Enums\OtpPurpose::ACTIVATION, $plainOtp);
    echo json_encode(['success' => $result['success']], JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_THROW_ON_ERROR);
}
PHP;

        return str_replace(
            ['__AUTOLOAD__', '__BOOTSTRAP__', '__KERNEL__', '__USER_ID__', '__OTP__', '__DIR__', '__INDEX__'],
            [
                var_export(base_path('vendor/autoload.php'), true),
                var_export(base_path('bootstrap/app.php'), true),
                var_export(Kernel::class, true),
                (string) $userId,
                var_export($plainOtp, true),
                var_export($dir, true),
                (string) $index,
            ],
            $template
        );
    }

    private function ptspWorkerScript(string $token, string $password, string $dir, int $index): string
    {
        $template = <<<'PHP'
require __AUTOLOAD__;
$app = require __BOOTSTRAP__;
$app->make(__KERNEL__::class)->bootstrap();
config(['database.default' => 'mysql_test']);
$token = __TOKEN__;
$password = __PASSWORD__;
$dir = __DIR__;
$index = __INDEX__;
file_put_contents($dir.DIRECTORY_SEPARATOR.'ready-'.$index, 'ready');
while (!file_exists($dir.DIRECTORY_SEPARATOR.'release')) { usleep(20000); }
try {
    $user = app(App\Actions\Authentication\RedeemPtspActivationTokenAction::class)->execute($token, $password);
    echo json_encode(['success' => true, 'user_id' => $user->id], JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_THROW_ON_ERROR);
}
PHP;

        return str_replace(
            ['__AUTOLOAD__', '__BOOTSTRAP__', '__KERNEL__', '__TOKEN__', '__PASSWORD__', '__DIR__', '__INDEX__'],
            [
                var_export(base_path('vendor/autoload.php'), true),
                var_export(base_path('bootstrap/app.php'), true),
                var_export(Kernel::class, true),
                var_export($token, true),
                var_export($password, true),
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
