<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\AdmissionPeriod;
use App\Models\OtpWaitlistEntry;
use App\Services\Authentication\Delivery\ArrayOtpDelivery;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

/** Runs the real database queue worker, the way the hosting cron does. */
class OtpWaitlistWorkerTest extends TestCase
{
    use RefreshDatabase;

    // The cron worker starts fresh, without the parent suite's accumulated memory.
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_worker_keeps_waiting_while_full_then_sends_exactly_once(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        ArrayOtpDelivery::clear();
        AdmissionPeriod::factory()->active()->create();
        config([
            'queue.default' => 'database',
            'ppdb.otp.global_max_per_window' => 1,
            'ppdb.otp.global_decay_seconds' => 60,
        ]);
        RateLimiter::hit('otp-send:global', 60);

        $this->post(route('register.store'), [
            'nik' => '3573010101390001',
            'full_name' => 'Calon Siswa Uji',
            'phone' => '081234567890',
            'consent' => '1',
            'whatsapp_consent' => '1',
        ])->assertRedirect(route('activation.form'));
        $this->assertSame(1, DB::table('jobs')->count());

        $this->travel(2)->minutes();
        RateLimiter::hit('otp-send:global', 60);
        $this->work();
        $this->assertSame([], ArrayOtpDelivery::all());
        $this->assertSame(1, DB::table('jobs')->count());

        $this->travel(2)->minutes();
        $this->work();
        $this->travel(2)->minutes();
        $this->work();

        $this->assertCount(1, ArrayOtpDelivery::all());
        $this->assertSame(0, OtpWaitlistEntry::query()->count());
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    private function work(): void
    {
        $this->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0])->assertSuccessful();
    }
}
