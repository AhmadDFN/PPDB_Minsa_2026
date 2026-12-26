<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\AccountStatus;
use App\Enums\OtpPurpose;
use App\Jobs\SendWaitlistedOtpJob;
use App\Models\AdmissionPeriod;
use App\Models\CommunicationConsent;
use App\Models\OtpWaitlistEntry;
use App\Models\User;
use App\Models\UserOtpToken;
use App\Services\Authentication\Delivery\ArrayOtpDelivery;
use App\Services\Authentication\OtpService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class OtpWaitlistTest extends TestCase
{
    use RefreshDatabase;

    public function test_rehearsal_shared_network_allows_fifty_registrations(): void
    {
        config(['ppdb.registration_ip_limit' => 0, 'ppdb.otp.global_max_per_window' => 100]);
        for ($i = 1; $i <= 50; $i++) {
            $this->register($i, sprintf('0812345%05d', $i))->assertSessionHasNoErrors();
        }
        $this->assertSame(50, User::query()->count());
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        ArrayOtpDelivery::clear();
        Queue::fake();
        AdmissionPeriod::factory()->active()->create();
        config(['ppdb.otp.global_max_per_window' => 1, 'ppdb.otp.global_decay_seconds' => 60, 'queue.default' => 'database']);
    }

    public function test_registration_joins_the_waitlist_when_capacity_is_full(): void
    {
        $this->fillCapacity();

        $response = $this->register(1)->assertRedirect(route('activation.form'));

        $this->assertStringContainsString('daftar tunggu', session('warning'));
        $this->assertMatchesRegularExpression('/\d+ menit/', session('warning'));
        $this->assertSame(1, OtpWaitlistEntry::query()->count());
        $this->assertSame(0, UserOtpToken::query()->count());
        $this->assertSame([], ArrayOtpDelivery::all());
        Queue::assertPushed(SendWaitlistedOtpJob::class, 1);

        $this->get(route('activation.form'))->assertOk()->assertSee('daftar tunggu');
    }

    public function test_waitlisted_otp_is_sent_with_expiry_counted_from_sending(): void
    {
        $user = $this->waitlistedUser();
        $this->travel(10)->minutes();

        $this->runJob();

        $token = UserOtpToken::query()->where('user_id', $user->id)->sole();
        $this->assertEqualsWithDelta(600, now()->diffInSeconds($token->expires_at), 2);
        $this->assertNotNull(ArrayOtpDelivery::latestOtpFor($user->phone));
        $this->assertSame(0, OtpWaitlistEntry::query()->count());
    }

    public function test_job_waits_again_while_capacity_is_still_full(): void
    {
        $this->waitlistedUser();

        $this->runJob()->assertReleased();

        $this->assertSame([], ArrayOtpDelivery::all());
        $this->assertSame(1, OtpWaitlistEntry::query()->count());
    }

    public function test_repeated_requests_keep_a_single_waitlist_entry(): void
    {
        $this->waitlistedUser();

        $this->post(route('activation.resend'))->assertSessionHas('warning');

        $this->assertSame(1, OtpWaitlistEntry::query()->count());
        Queue::assertPushed(SendWaitlistedOtpJob::class, 1);
    }

    public function test_job_never_sends_to_an_activated_account(): void
    {
        $this->waitlistedUser()->update(['account_status' => AccountStatus::ACTIVE]);

        $this->assertNothingSentAfterCapacityReturns();
    }

    public function test_job_never_sends_to_a_replaced_phone_number(): void
    {
        $this->waitlistedUser()->update(['phone' => '081299999999']);

        $this->assertNothingSentAfterCapacityReturns();
    }

    public function test_job_never_sends_after_consent_is_revoked(): void
    {
        $user = $this->waitlistedUser();
        CommunicationConsent::query()->where('user_id', $user->id)->update(['is_granted' => false]);

        $this->assertNothingSentAfterCapacityReturns();
    }

    public function test_sync_queue_never_promises_an_automatic_send(): void
    {
        config(['queue.default' => 'sync']);
        $this->fillCapacity();

        $this->register(1)->assertRedirect(route('activation.form'));

        $this->assertStringNotContainsString('daftar tunggu', session('warning'));
        $this->assertSame(0, OtpWaitlistEntry::query()->count());
    }

    public function test_duplicate_job_does_not_send_twice(): void
    {
        $this->waitlistedUser();
        OtpWaitlistEntry::query()->update(['claimed_at' => now()]);
        $this->travel(2)->minutes();

        $this->runJob()->assertNotReleased();

        $this->assertSame([], ArrayOtpDelivery::all());
    }

    public function test_abandoned_claim_does_not_block_a_new_request(): void
    {
        $this->waitlistedUser();
        OtpWaitlistEntry::query()->update(['claimed_at' => now()]);
        $this->travel(6)->minutes();

        $this->post(route('activation.resend'))->assertSessionHas('success');

        $this->assertCount(1, ArrayOtpDelivery::all());
        $this->assertSame(0, OtpWaitlistEntry::query()->count());
    }

    public function test_one_phone_gets_at_most_three_otps_per_hour_across_accounts_and_formats(): void
    {
        config(['ppdb.otp.global_max_per_window' => 100]);
        $this->register(1, '081234567890')->assertRedirect(route('activation.form'));
        $this->register(2, '6281234567890')->assertRedirect(route('activation.form'));
        $this->register(3, '+6281234567890')->assertRedirect(route('activation.form'));

        $this->register(4, '081234567890')->assertSessionHasErrors('phone');

        $this->assertCount(3, ArrayOtpDelivery::all());
        $this->assertSame(3, User::query()->count());

        $this->travel(61)->minutes();
        $this->register(4, '081234567890')->assertSessionHasNoErrors();
        $this->assertCount(4, ArrayOtpDelivery::all());
    }

    public function test_waitlisted_requests_count_towards_the_phone_limit(): void
    {
        $this->fillCapacity();
        foreach ([1, 2, 3] as $i) {
            $this->register($i)->assertSessionHasNoErrors();
        }

        $this->register(4)->assertSessionHasErrors('phone');
        $this->assertSame(3, OtpWaitlistEntry::query()->count());
    }

    public function test_failed_delivery_does_not_use_up_the_phone_limit(): void
    {
        config(['ppdb.otp.global_max_per_window' => 100]);
        ArrayOtpDelivery::failNext();
        foreach ([1, 2, 3, 4] as $i) {
            $this->register($i)->assertSessionHasNoErrors();
        }

        $this->assertCount(3, ArrayOtpDelivery::all());
    }

    public function test_registration_is_limited_per_ip(): void
    {
        config(['ppdb.otp.global_max_per_window' => 100]);
        for ($i = 1; $i <= 30; $i++) {
            $this->register($i, sprintf('0812345%05d', $i))->assertSessionHasNoErrors();
        }

        $this->register(31, '081234599999')->assertSessionHasErrors('nik');
        $this->assertSame(30, User::query()->count());
    }

    private function register(int $number, string $phone = '081234567890'): TestResponse
    {
        return $this->post(route('register.store'), [
            'nik' => sprintf('357301010139%04d', $number),
            'full_name' => 'Calon Siswa Uji',
            'phone' => $phone,
            'consent' => '1',
            'whatsapp_consent' => '1',
        ]);
    }

    private function fillCapacity(): void
    {
        RateLimiter::hit('otp-send:global', 60);
    }

    private function waitlistedUser(): User
    {
        $this->fillCapacity();
        $this->register(1);

        return User::query()->sole();
    }

    private function runJob(): SendWaitlistedOtpJob
    {
        $job = (new SendWaitlistedOtpJob(OtpWaitlistEntry::query()->sole()->id))->withFakeQueueInteractions();
        $job->handle(app(OtpService::class));

        return $job;
    }

    private function assertNothingSentAfterCapacityReturns(): void
    {
        $this->travel(2)->minutes();
        $this->runJob();

        $this->assertSame([], ArrayOtpDelivery::all());
        $this->assertSame(0, OtpWaitlistEntry::query()->count());
        $this->assertSame(0, UserOtpToken::query()->where('purpose', OtpPurpose::ACTIVATION->value)->count());
    }
}
