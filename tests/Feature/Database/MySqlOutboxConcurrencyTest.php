<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Enums\AccountStatus;
use App\Enums\AdmissionPeriodStatus;
use App\Enums\DocumentVerificationStatus;
use App\Enums\OutboxStatus;
use App\Enums\RegistrationStatus;
use App\Models\AdmissionPeriod;
use App\Models\AdmissionPeriodProgram;
use App\Models\Applicant;
use App\Models\CommunicationConsent;
use App\Models\CommunicationOutbox;
use App\Models\DocumentRequirement;
use App\Models\InterviewBatch;
use App\Models\Program;
use App\Models\Registration;
use App\Models\RegistrationDocument;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MySqlOutboxConcurrencyTest extends TestCase
{
    private const TEST_DATABASE = 'ppdb_minsatama_cc_concurrency_test';

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('OUTBOX_MYSQL_CONCURRENCY') !== '1') {
            $this->markTestSkipped('Outbox MySQL concurrency tests require OUTBOX_MYSQL_CONCURRENCY=1.');
        }

        config(['database.default' => 'mysql_test']);
        DB::purge('mysql_test');

        $database = (string) config('database.connections.mysql_test.database');
        if ($database !== self::TEST_DATABASE) {
            $this->fail('Refusing to run outbox concurrency tests against an unexpected database.');
        }

        $this->seed(RoleAndPermissionSeeder::class);
        $this->runId = bin2hex(random_bytes(8));

        // Clean tables left by prior test class (no RefreshDatabase on MariaDB)
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (['communication_outbox', 'non_consent_contact_logs', 'registration_logs', 'registration_documents', 'registration_document_revisions', 'registration_consents', 'registrations', 'applicants', 'users', 'interview_batches', 'admission_period_programs', 'admission_periods', 'document_requirements', 'communication_consents', 'communication_settings', 'communication_channels', 'communication_channel_credentials', 'model_has_permissions', 'model_has_roles', 'role_has_permissions'] as $table) {
            DB::table($table)->truncate();
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        $this->seed(RoleAndPermissionSeeder::class);
    }

    private string $runId;

    // Item 1: Concurrent dispatch — two admins send same batch, no duplicate outbox.
    public function test_concurrent_dispatch_no_duplicate_outbox(): void
    {
        $admin = $this->createAdmin();
        $batch = $this->createBatchWithRegistration(1);

        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ppdb-outbox-dispatch-'.$this->runId;
        mkdir($dir);

        try {
            $processes = [];
            for ($i = 0; $i < 2; $i++) {
                $process = new Process([
                    PHP_BINARY, '-r', $this->dispatchWorkerScript($batch->id, $admin->id, $dir, $i),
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

            // The losing admin must get a normal empty result, not a duplicate-key exception.
            foreach ($results as $result) {
                $this->assertTrue($result['success'] ?? false, 'Dispatch worker failed: '.($result['error'] ?? 'no output'));
            }

            // Exactly 1 outbox entry despite concurrent dispatch
            $count = CommunicationOutbox::where('interview_batch_id', $batch->id)->count();
            $this->assertSame(1, $count, 'Concurrent dispatch must not create duplicate outbox entries.');

            // At least one worker reported creating entries
            $totalCreated = array_sum(array_column($results, 'sent_count'));
            $this->assertSame(1, $totalCreated, 'Exactly one worker must create the entry; the other finds it existing.');
        } finally {
            $this->cleanupDir($dir);
        }
    }

    // Item 2: Concurrent worker processing — same outbox entry not sent twice.
    public function test_concurrent_worker_no_duplicate_send(): void
    {
        $admin = $this->createAdmin();
        $batch = $this->createBatchWithRegistration(1);

        // Pre-create the outbox entry in PENDING status
        $entry = CommunicationOutbox::create([
            'interview_batch_id' => $batch->id,
            'registration_id' => Registration::where('interview_batch_id', $batch->id)->value('id'),
            'recipient_phone' => '081234560001',
            'message_body' => 'Test message',
            'idempotency_key' => "{$batch->id}:test:{$this->runId}:v1",
            'notification_type' => 'schedule',
            'schedule_version' => 'v1',
            'status' => OutboxStatus::PENDING->value,
            'attempts' => 0,
        ]);

        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ppdb-outbox-worker-'.$this->runId;
        mkdir($dir);

        try {
            $processes = [];
            for ($i = 0; $i < 2; $i++) {
                $process = new Process([
                    PHP_BINARY, '-r', $this->workerProcessingScript($entry->id, $dir, $i),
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

            // Only one worker should have processed (claim returns non-null)
            $processedCount = count(array_filter($results, fn ($r) => ($r['processed'] ?? false) === true));
            $this->assertSame(1, $processedCount, 'Exactly one worker must process the entry; the other must be blocked by lockForUpdate.');

            // Entry should have exactly 1 attempt
            $entry->refresh();
            $this->assertSame(1, $entry->attempts, 'Only one attempt must be recorded.');
            $this->assertNotSame(OutboxStatus::PENDING->value, $entry->status, 'Entry must have transitioned from PENDING.');
        } finally {
            $this->cleanupDir($dir);
        }
    }

    private function createAdmin(): User
    {
        $user = User::factory()->admin()->create([
            'email' => 'outbox-cc-'.$this->runId.'-'.uniqid().'@example.test',
            'account_status' => AccountStatus::ACTIVE,
            'email_verified_at' => now(),
        ]);
        $user->assignRole('admin_ppdb');

        return $user;
    }

    private function createBatchWithRegistration(int $count): InterviewBatch
    {
        $period = AdmissionPeriod::factory()->create([
            'status' => AdmissionPeriodStatus::ACTIVE,
            'is_active' => false,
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

        $batch = InterviewBatch::factory()->create([
            'admission_period_id' => $period->id,
            'is_active' => true,
            'sequence_start' => 1,
            'sequence_end' => 100,
        ]);

        for ($i = 0; $i < $count; $i++) {
            $user = User::factory()->applicant()->create([
                'account_status' => AccountStatus::ACTIVE,
                'phone_verified_at' => now(),
                'phone' => '08123456'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
            ]);
            $applicant = Applicant::factory()->for($user)->create();

            $registration = Registration::factory()->create([
                'applicant_id' => $applicant->id,
                'admission_period_id' => $period->id,
                'admission_period_program_id' => $periodProgram->id,
                'status' => RegistrationStatus::SUBMITTED,
                'submitted_at' => now(),
                'registration_number' => '27000'.($i + 1),
                'verified_at' => now(),
                'verified_by' => $user->id,
                'data_revision' => 1,
                'submitted_data_revision' => 1,
                'common_published_at' => now(),
                'schedule_revision' => 1,
                'queue_sequence' => $i + 1,
                'interview_batch_id' => $batch->id,
            ]);

            RegistrationDocument::factory()->create([
                'registration_id' => $registration->id,
                'document_requirement_id' => $requirement->id,
                'verification_status' => DocumentVerificationStatus::APPROVED,
                'verified_at' => now(),
            ]);

            CommunicationConsent::create([
                'user_id' => $user->id,
                'registration_id' => $registration->id,
                'purpose' => CommunicationConsent::WHATSAPP_COMMUNICATION,
                'consent_version' => '1.0',
                'statement_text' => 'Test consent',
                'is_granted' => true,
                'decided_at' => now(),
            ]);
        }

        return $batch;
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

    private function dispatchWorkerScript(int $batchId, int $adminId, string $dir, int $index): string
    {
        $template = <<<'PHP'
require __AUTOLOAD__;
$app = require __BOOTSTRAP__;
$app->make(__KERNEL__::class)->bootstrap();
config(['database.default' => 'mysql_test']);
$batchId = __BATCH_ID__;
$adminId = __ADMIN_ID__;
$dir = __DIR__;
$index = __INDEX__;
file_put_contents($dir.DIRECTORY_SEPARATOR.'ready-'.$index, 'ready');
while (!file_exists($dir.DIRECTORY_SEPARATOR.'release')) { usleep(20000); }
try {
    $batch = App\Models\InterviewBatch::findOrFail($batchId);
    $admin = App\Models\User::findOrFail($adminId);
    $result = app(App\Services\Communication\ScheduleNotificationService::class)->createOutboxEntries($batch, $admin);
    echo json_encode(['success' => true, 'sent_count' => $result['sent_count']], JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'sent_count' => 0, 'error' => $e->getMessage()], JSON_THROW_ON_ERROR);
}
PHP;

        return str_replace(
            ['__AUTOLOAD__', '__BOOTSTRAP__', '__KERNEL__', '__BATCH_ID__', '__ADMIN_ID__', '__DIR__', '__INDEX__'],
            [
                var_export(base_path('vendor/autoload.php'), true),
                var_export(base_path('bootstrap/app.php'), true),
                var_export(Kernel::class, true),
                (string) $batchId,
                (string) $adminId,
                var_export($dir, true),
                (string) $index,
            ],
            $template
        );
    }

    private function workerProcessingScript(int $entryId, string $dir, int $index): string
    {
        $template = <<<'PHP'
require __AUTOLOAD__;
$app = require __BOOTSTRAP__;
$app->make(__KERNEL__::class)->bootstrap();
config(['database.default' => 'mysql_test']);
$entryId = __ENTRY_ID__;
$dir = __DIR__;
$index = __INDEX__;
file_put_contents($dir.DIRECTORY_SEPARATOR.'ready-'.$index, 'ready');
while (!file_exists($dir.DIRECTORY_SEPARATOR.'release')) { usleep(20000); }
try {
    // Replicate the claim logic: lock, check status, attempt to transition
    $claimed = DB::transaction(function () use ($entryId) {
        $entry = App\Models\CommunicationOutbox::query()
            ->whereKey($entryId)
            ->lockForUpdate()
            ->first();
        if (!$entry) return false;
        if (!in_array($entry->status, ['pending', 'failed'], true)) return false;
        if ($entry->attempts >= 3) return false;
        $entry->update([
            'status' => 'processing',
            'attempts' => $entry->attempts + 1,
        ]);
        return true;
    });
    echo json_encode(['processed' => $claimed], JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    echo json_encode(['processed' => false, 'error' => $e->getMessage()], JSON_THROW_ON_ERROR);
}
PHP;

        return str_replace(
            ['__AUTOLOAD__', '__BOOTSTRAP__', '__KERNEL__', '__ENTRY_ID__', '__DIR__', '__INDEX__'],
            [
                var_export(base_path('vendor/autoload.php'), true),
                var_export(base_path('bootstrap/app.php'), true),
                var_export(Kernel::class, true),
                (string) $entryId,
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
