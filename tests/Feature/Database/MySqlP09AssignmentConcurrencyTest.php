<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Actions\Interview\StartInterviewSessionAction;
use App\Actions\Registration\ApproveAndAssignQueueNumberAction;
use App\Enums\DocumentVerificationStatus;
use App\Models\InterviewAssessmentRevision;
use App\Models\InterviewAttendance;
use App\Models\InterviewBatch;
use App\Models\InterviewSession;
use App\Models\InterviewStage;
use App\Models\User;
use App\Services\Interview\InterviewAssignmentService;
use App\Services\Interview\InterviewAttendanceService;
use App\Services\Interview\InterviewScoringService;
use App\Services\Registration\RegistrationReviewLeaseService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Process;
use Tests\Support\P07ReadyRegistration;
use Tests\TestCase;

class MySqlP09AssignmentConcurrencyTest extends TestCase
{
    use P07ReadyRegistration;

    public function test_concurrent_start_and_revoke_use_same_period_lock(): void
    {
        if (getenv('P09_MYSQL_CONCURRENCY') !== '1') {
            $this->markTestSkipped('Requires owned disposable MariaDB lab.');
        }
        $lab = getenv('PPDBM_LAB_DATADIR');
        $this->assertTrue(is_string($lab) && is_dir($lab));
        config(['database.default' => 'mysql_test']);
        DB::purge('mysql_test');
        $identity = DB::selectOne('SELECT @@datadir AS datadir, @@port AS port, DATABASE() AS db');
        $this->assertSame(realpath($lab), realpath($identity->datadir));
        $this->assertSame('ppdb_minsatama_cc_concurrency_test', $identity->db);
        $this->assertSame((string) getenv('DB_TEST_PORT'), (string) $identity->port);
        $this->assertSame('array', config('ppdb.otp.delivery_driver'));
        $this->seed(RoleAndPermissionSeeder::class);
        Storage::fake('ppdb_private');
        $reg = $this->readyRegistration();
        $batch = InterviewBatch::factory()->create([
            'admission_period_id' => $reg->admission_period_id, 'batch_number' => 1,
            'sequence_start' => 101, 'sequence_end' => 110, 'quota' => 10,
            'schedule_kind' => 'common', 'interview_date' => now()->addDay()->toDateString(),
        ]);
        $admin = User::factory()->admin()->create();
        $admin->assignRole('admin_ppdb');
        $super = User::factory()->admin()->create();
        $super->assignRole('superadmin');
        $reg->documents()->update(['verification_status' => DocumentVerificationStatus::APPROVED]);
        $lease = app(RegistrationReviewLeaseService::class)->acquire($reg, $admin);
        $reg = app(ApproveAndAssignQueueNumberAction::class)->execute($reg, $admin, null, null, $lease->generation);
        $stage = InterviewStage::factory()->create(['admission_period_id' => $reg->admission_period_id, 'code' => 'STAGE_1', 'stage_order' => 1]);
        $actor = User::factory()->admin()->create();
        $actor->assignRole('interviewer');
        $assignment = app(InterviewAssignmentService::class)->setAssignment($super, $actor, $stage, $batch, true, false, 'Synthetic grant');
        $attendance = app(InterviewAttendanceService::class);
        $ids = [$reg->id, $stage->id, $batch->id, $actor->id, $super->id, $assignment->id];
        $results = $this->race($ids, ['check-in', 'check-in']);
        $this->assertSame('ok', $results[0]['result']);
        $this->assertSame('ok', $results[1]['result']);
        $this->assertSame(1, InterviewAttendance::query()->where('registration_id', $reg->id)->count());
        $this->assertSame(1, DB::table('admin_configuration_audit_logs')->where('entity_type', 'interview_attendance')->where('action', 'checked_in')->count());
        $attendance->recordPhysical($admin, $reg, $batch, $reg->data_revision, $reg->schedule_revision, 0, 'matched', 'Synthetic originals checked');

        $ids = [$reg->id, $stage->id, $batch->id, $actor->id, $super->id, $assignment->id];

        $results = $this->race($ids, ['start', 'start']);
        $this->assertSame('ok', $results[0]['result']);
        $this->assertSame('ok', $results[1]['result']);
        $this->assertSame($results[0]['session'], $results[1]['session']);
        $this->assertSame(1, InterviewSession::query()->where('registration_id', $reg->id)->count());

        $results = $this->race($ids, ['start', 'revoke']);
        $this->assertSame('ok', $results[1]['result']);
        $this->assertContains($results[0]['result'], ['ok', 'denied']);
        $this->assertFalse($assignment->fresh()->is_active);
        $this->assertSame(1, InterviewSession::query()->where('registration_id', $reg->id)->count());
        try {
            app(StartInterviewSessionAction::class)->execute($actor, $reg, $stage, $assignment->id);
            $this->fail('Revoked assignment started a session.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        // Restore assignment explicitly before exercising finalization races.
        $assignment = app(InterviewAssignmentService::class)->setAssignment($super, $actor, $stage, $batch, true, false, 'Synthetic regrant');
        $session = InterviewSession::query()->where('registration_id', $reg->id)->sole();
        $scoring = app(InterviewScoringService::class);
        $scoring->save($actor, $session, $reg->data_revision, $reg->schedule_revision, 0, 1, ['jilid' => 'Jilid 1'], null, false);
        $raceIds = [...$ids, $session->id, $admin->id, 1];
        $results = $this->race($raceIds, ['final', 'hold']);
        $this->assertSame('ok', $results[1]['result']);
        $this->assertContains($results[0]['result'], ['ok', 'conflict']);
        $revision = InterviewAssessmentRevision::query()->where('interview_session_id', $session->id)->orderByDesc('revision')->firstOrFail();
        $this->assertSame($results[0]['result'] === 'ok' ? 'final' : 'draft', $revision->status);
        $this->assertSame($results[0]['result'] === 'ok' ? 2 : 1, $revision->revision);
        $this->assertSame('mismatch', InterviewAttendance::query()->where('registration_id', $reg->id)->sole()->physical);
        $attendance->recordPhysical($admin, $reg, $batch, $reg->data_revision, $reg->schedule_revision, 2, 'matched', 'Synthetic originals rechecked');
        if ($revision->status === 'final') {
            $reopened = $scoring->reopen($super, $session->fresh(), $revision->revision, 'Synthetic reopen');
            $expected = $reopened['revision'];
        } else {
            $expected = $revision->revision;
        }
        $raceIds = [...$ids, $session->id, $admin->id, $expected];
        $results = $this->race($raceIds, ['final', 'revoke']);
        $this->assertSame('ok', $results[1]['result']);
        $this->assertContains($results[0]['result'], ['ok', 'denied']);
        $revision = InterviewAssessmentRevision::query()->where('interview_session_id', $session->id)->orderByDesc('revision')->firstOrFail();
        $this->assertSame($results[0]['result'] === 'ok' ? 'final' : 'draft', $revision->status);
        $this->assertSame($expected + ($results[0]['result'] === 'ok' ? 1 : 0), $revision->revision);
        $this->assertFalse($assignment->fresh()->is_active);
        try {
            $scoring->save($actor, $session->fresh(), $reg->data_revision, $reg->schedule_revision, $revision->revision, 1, ['jilid' => 'Jilid 3'], null, true);
            $this->fail('Revoked assignment finalized a score.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    private function race(array $ids, array $modes): array
    {
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ppdb-p09-race-'.bin2hex(random_bytes(8));
        mkdir($dir);
        $processes = [];
        try {
            foreach ($modes as $index => $mode) {
                $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'mysql_test']);
$lab = getenv('PPDBM_LAB_DATADIR');
$r = Illuminate\Support\Facades\DB::selectOne('SELECT @@datadir AS datadir, @@port AS port, DATABASE() AS db');
if (!$lab || realpath($r->datadir) !== realpath($lab) || (string)$r->port !== getenv('DB_TEST_PORT') || $r->db !== 'ppdb_minsatama_cc_concurrency_test' || config('ppdb.otp.delivery_driver') !== 'array') exit(3);
[$rid,$sid,$bid,$uid,$super,$aid] = __IDS__;
$dir=__DIR__;
file_put_contents($dir.DIRECTORY_SEPARATOR.'ready-'.__INDEX__, 'ready');
while (!file_exists($dir.DIRECTORY_SEPARATOR.'release')) usleep(20000);
try {
    $user=App\Models\User::findOrFail($uid);
    $stage=App\Models\InterviewStage::findOrFail($sid);
    if (__MODE__ === 'start') {
        $session=app(App\Actions\Interview\StartInterviewSessionAction::class)->execute($user,App\Models\Registration::findOrFail($rid),$stage,$aid);
        echo json_encode(['result'=>'ok','session'=>$session->id]);
    } elseif (__MODE__ === 'check-in') {
        $reg=App\Models\Registration::findOrFail($rid);
        app(App\Services\Interview\InterviewAttendanceService::class)->checkIn($user,$reg,App\Models\InterviewBatch::findOrFail($bid),$reg->data_revision,$reg->schedule_revision);
        echo json_encode(['result'=>'ok']);
    } elseif (__MODE__ === 'final') {
        $reg=App\Models\Registration::findOrFail($rid);
        app(App\Services\Interview\InterviewScoringService::class)->save($user,App\Models\InterviewSession::findOrFail(__IDS__[6]),$reg->data_revision,$reg->schedule_revision,__IDS__[8],1,['jilid'=>'Jilid 2'],null,true);
        echo json_encode(['result'=>'ok']);
    } elseif (__MODE__ === 'hold') {
        $reg=App\Models\Registration::findOrFail($rid);
        app(App\Services\Interview\InterviewAttendanceService::class)->recordPhysical(App\Models\User::findOrFail(__IDS__[7]),$reg,App\Models\InterviewBatch::findOrFail($bid),$reg->data_revision,$reg->schedule_revision,1,'mismatch','Synthetic hold race');
        echo json_encode(['result'=>'ok']);
    } else {
        app(App\Services\Interview\InterviewAssignmentService::class)->setAssignment(App\Models\User::findOrFail($super),$user,$stage,App\Models\InterviewBatch::findOrFail($bid),false,false,'Synthetic revoke');
        echo json_encode(['result'=>'ok']);
    }
} catch (Symfony\Component\HttpKernel\Exception\HttpException $e) {
    echo json_encode(['result'=>$e->getStatusCode()===403?'denied':($e->getStatusCode()===409?'conflict':'unexpected')]);
} catch (Throwable $e) {
    echo json_encode(['result'=>'unexpected','type'=>get_class($e)]);
}
PHP;
                $script = strtr($script, ['__IDS__' => var_export($ids, true), '__DIR__' => var_export($dir, true), '__INDEX__' => var_export((string) $index, true), '__MODE__' => var_export($mode, true)]);
                $env = [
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
                    'DB_TEST_DATABASE' => 'ppdb_minsatama_cc_concurrency_test',
                    'DB_TEST_USERNAME' => (string) config('database.connections.mysql_test.username'),
                    'DB_TEST_PASSWORD' => (string) config('database.connections.mysql_test.password'),
                    'DB_TEST_SOCKET' => '',
                ];
                $worker = $dir.DIRECTORY_SEPARATOR.'worker-'.$index.'.php';
                file_put_contents($worker, "<?php\n".$script);
                $process = new Process([PHP_BINARY, $worker], base_path(), $env, null, 30);
                $process->start();
                $processes[] = $process;
            }
            $deadline = microtime(true) + 15;
            while (count(glob($dir.DIRECTORY_SEPARATOR.'ready-*') ?: []) < count($modes)) {
                foreach ($processes as $process) {
                    if (! $process->isRunning()) {
                        $error = $process->getErrorOutput();
                        $category = str_contains($error, 'Parse error') ? 'parse' : (str_contains($error, 'SQLSTATE') ? 'database' : 'other');
                        $this->fail('P09 worker exited before barrier: '.$process->getExitCode().' / '.$category);
                    }
                }
                if (microtime(true) > $deadline) {
                    $this->fail('P09 worker barrier timed out.');
                }
                usleep(50000);
            }
            touch($dir.DIRECTORY_SEPARATOR.'release');
            $results = [];
            foreach ($processes as $process) {
                $this->assertSame(0, $process->wait());
                $result = json_decode(trim($process->getOutput()), true);
                $this->assertIsArray($result);
                $results[] = $result;
            }

            return $results;
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
            foreach (glob($dir.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($dir);
        }
    }
}
