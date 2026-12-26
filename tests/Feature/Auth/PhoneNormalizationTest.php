<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Models\AdmissionPeriod;
use App\Models\User;
use App\Services\Authentication\Delivery\ArrayOtpDelivery;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PhoneNormalizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        ArrayOtpDelivery::clear();
    }

    /** @return array<string, array{string}> */
    public static function phoneFormats(): array
    {
        return ['08' => ['081234567890'], '62' => ['6281234567890'], '+62' => ['+6281234567890']];
    }

    #[DataProvider('phoneFormats')]
    public function test_registration_stores_one_canonical_format(string $phone): void
    {
        AdmissionPeriod::factory()->active()->create();

        $this->register($phone)->assertRedirect(route('activation.form'));

        $this->assertSame('081234567890', User::query()->sole()->phone);
    }

    public function test_pending_recovery_accepts_the_same_number_in_another_format(): void
    {
        AdmissionPeriod::factory()->active()->create();
        $this->register('081234567890');

        $this->register('+6281234567890')->assertSessionHasNoErrors()->assertRedirect(route('activation.form'));
    }

    public function test_pending_recovery_accepts_a_legacy_62_row(): void
    {
        AdmissionPeriod::factory()->active()->create();
        $this->register('081234567890');
        User::query()->sole()->update(['phone' => '6281234567890']);

        $this->register('081234567890')->assertSessionHasNoErrors()->assertRedirect(route('activation.form'));
    }

    public function test_self_service_change_rejects_same_number_in_another_format(): void
    {
        $this->actingAs($this->activeApplicant())->post(route('applicant.phone_change.initiate'), [
            'current_password' => 'password123',
            'new_phone' => '+6281234567890',
        ])->assertSessionHasErrors('new_phone');
    }

    public function test_self_service_change_stores_canonical_number(): void
    {
        $user = $this->activeApplicant();
        $this->actingAs($user)->post(route('applicant.phone_change.initiate'), [
            'current_password' => 'password123',
            'new_phone' => '+6281234567899',
        ]);
        $this->post(route('applicant.phone_change.verify_old'), ['old_otp' => ArrayOtpDelivery::latestOtpFor('081234567890')]);
        $this->post(route('applicant.phone_change.verify_new'), ['new_otp' => ArrayOtpDelivery::latestOtpFor('081234567899')]);

        $this->assertSame('081234567899', $user->fresh()->phone);
    }

    public function test_failed_otp_to_new_number_is_a_message_and_can_be_retried(): void
    {
        $user = $this->activeApplicant();
        $this->actingAs($user)->post(route('applicant.phone_change.initiate'), [
            'current_password' => 'password123',
            'new_phone' => '081234567899',
        ]);
        $oldOtp = ArrayOtpDelivery::latestOtpFor('081234567890');

        ArrayOtpDelivery::failNext();
        $this->post(route('applicant.phone_change.verify_old'), ['old_otp' => $oldOtp])
            ->assertRedirect()->assertSessionHasErrors('old_otp');
        $this->assertNull(ArrayOtpDelivery::latestOtpFor('081234567899'));

        $this->post(route('applicant.phone_change.verify_old'), ['old_otp' => $oldOtp])
            ->assertRedirect(route('applicant.phone_change.form'))->assertSessionHas('success');
        $this->assertNotNull(ArrayOtpDelivery::latestOtpFor('081234567899'));
    }

    public function test_wrong_old_otp_never_unlocks_the_retry_path(): void
    {
        $this->actingAs($this->activeApplicant())->post(route('applicant.phone_change.initiate'), [
            'current_password' => 'password123',
            'new_phone' => '081234567899',
        ]);
        $wrong = ArrayOtpDelivery::latestOtpFor('081234567890') === '111111' ? '222222' : '111111';

        $this->post(route('applicant.phone_change.verify_old'), ['old_otp' => $wrong])->assertSessionHasErrors('old_otp');
        $this->post(route('applicant.phone_change.verify_old'), ['old_otp' => $wrong])->assertSessionHasErrors('old_otp');

        $this->assertNull(ArrayOtpDelivery::latestOtpFor('081234567899'));
    }

    private function register(string $phone)
    {
        return $this->post(route('register.store'), [
            'nik' => '3573010101390001',
            'full_name' => 'Fulan bin Fulan',
            'phone' => $phone,
            'consent' => '1',
            'whatsapp_consent' => '1',
        ]);
    }

    private function activeApplicant(): User
    {
        return User::factory()->create([
            'phone' => '081234567890',
            'account_status' => AccountStatus::ACTIVE,
            'account_type' => AccountType::APPLICANT,
            'phone_verified_at' => now(),
            'password' => Hash::make('password123'),
            'password_is_initial' => false,
        ]);
    }
}
