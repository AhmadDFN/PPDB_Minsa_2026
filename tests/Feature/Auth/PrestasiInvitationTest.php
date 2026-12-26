<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Actions\Authentication\CompleteApplicantActivationAction;
use App\Enums\AccountStatus;
use App\Enums\OtpPurpose;
use App\Models\AdmissionPeriod;
use App\Models\PrestasiInvitation;
use App\Models\PtspActivationToken;
use App\Models\Registration;
use App\Models\User;
use App\Services\Authentication\OtpService;
use App\Services\Authentication\PrestasiInvitationService;
use App\Support\NikManager;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * P06A RED/GREEN: private Prestasi invitation lifecycle through the real
 * registration, OTP activation and PTSP redemption paths.
 */
class PrestasiInvitationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function prestasiPeriod(): AdmissionPeriod
    {
        // Private Prestasi window runs before the public Umum window opens.
        return AdmissionPeriod::factory()->active()->create([
            'start_date' => now()->addDays(5),
            'end_date' => now()->addDays(35),
            'prestasi_start_date' => now()->subDays(2),
            'prestasi_end_date' => now()->addDays(3),
        ]);
    }

    private function umumPeriod(): AdmissionPeriod
    {
        return AdmissionPeriod::factory()->active()->create();
    }

    /**
     * @return array{0: PrestasiInvitation, 1: string}
     */
    private function issueInvitation(AdmissionPeriod $period, array $overrides = [], ?string $batchExpiry = null): array
    {
        $superadmin = User::factory()->admin()->create();
        $superadmin->assignRole('superadmin');

        $generated = app(PrestasiInvitationService::class)->generateBatch(
            issuer: $superadmin,
            period: $period,
            issuerSource: 'tk_ra_paud_asal',
            issuerName: 'TK Pertiwi Uji',
            count: 1,
            expiresAt: $batchExpiry === null ? now()->addDays(2) : Carbon::parse($batchExpiry),
        );

        $invitation = $generated['batch']->invitations()->firstOrFail();
        if (isset($overrides['expires_at'])) {
            $invitation->forceFill(['expires_at' => $overrides['expires_at']])->save();
        }

        if (($overrides['status'] ?? null) === PrestasiInvitation::STATUS_REVOKED) {
            app(PrestasiInvitationService::class)->revoke($invitation, $superadmin);
            $invitation->refresh();
        }

        return [$invitation, $generated['codes'][0]];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(string $nik, string $code = '', string $name = 'Calon Siswa Prestasi'): array
    {
        $payload = [
            'nik' => $nik,
            'full_name' => $name,
            'phone' => '081234567890',
            'consent' => '1',
            'whatsapp_consent' => '1',
        ];

        if ($code !== '') {
            $payload['invitation_code'] = $code;
        }

        return $payload;
    }

    public function test_registration_without_code_uses_umum_pathway_when_public_window_open(): void
    {
        $this->umumPeriod();

        $this->post(route('register.store'), $this->payload('3573010101190001'))
            ->assertRedirect(route('activation.form'));

        $registration = Registration::query()->firstOrFail();
        $this->assertSame('umum', $registration->pathway);
        $this->assertSame(0, PrestasiInvitation::query()->count());
    }

    public function test_public_registration_blocked_when_umum_window_closed(): void
    {
        $this->prestasiPeriod();

        $response = $this->post(route('register.store'), $this->payload('3573010101190002'));

        $response->assertSessionHasErrors(['nik']);
        $this->assertStringContainsString('Umum belum dibuka', (string) session('errors')->first('nik'));
        $this->assertSame(0, User::query()->whereNotNull('nik_lookup_hash')->count());
    }

    public function test_valid_invitation_creates_prestasi_registration_and_reserves_token(): void
    {
        $period = $this->prestasiPeriod();
        [$invitation, $code] = $this->issueInvitation($period);

        $this->post(route('invitation.register.store'), $this->payload('3573010101190003', $code))
            ->assertRedirect(route('activation.form'));

        $registration = Registration::query()->firstOrFail();
        $this->assertSame('prestasi', $registration->pathway);

        $invitation->refresh();
        $this->assertSame(PrestasiInvitation::STATUS_RESERVED, $invitation->status);
        $this->assertSame($registration->id, $invitation->registration_id);
        $this->assertSame(NikManager::hash('3573010101190003'), $invitation->nik_hash);
        $this->assertNotNull($invitation->reserved_at);
    }

    public function test_unknown_malformed_and_other_period_codes_are_rejected_without_fallback(): void
    {
        $period = $this->prestasiPeriod();

        // Unknown 32-hex code.
        $this->post(route('invitation.register.store'), $this->payload('3573010101190004', str_repeat('A', 32)))
            ->assertSessionHasErrors(['nik']);

        // Malformed code rejected by request validation.
        $this->post(route('invitation.register.store'), $this->payload('3573010101190004', 'bukan-kode'))
            ->assertSessionHasErrors(['invitation_code']);

        // Code from another period is not usable.
        $period->forceFill(['is_active' => false])->save();
        $otherPeriod = AdmissionPeriod::factory()->active()->create([
            'start_date' => now()->addDays(6), 'end_date' => now()->addDays(30),
            'prestasi_start_date' => now()->subDay(), 'prestasi_end_date' => now()->addDays(3),
        ]);
        [, $otherCode] = $this->issueInvitation($otherPeriod);
        $otherPeriod->forceFill(['is_active' => false])->save();
        $period->forceFill(['is_active' => true])->save();

        $this->post(route('invitation.register.store'), $this->payload('3573010101190004', $otherCode))
            ->assertSessionHasErrors(['nik']);

        $this->assertSame(0, Registration::query()->count());
    }

    public function test_expired_and_revoked_invitations_are_rejected(): void
    {
        $period = $this->prestasiPeriod();

        [$expired, $expiredCode] = $this->issueInvitation($period, ['expires_at' => now()->subMinute()]);
        $this->post(route('invitation.register.store'), $this->payload('3573010101190005', $expiredCode))
            ->assertSessionHasErrors(['nik']);
        $this->assertSame(PrestasiInvitation::STATUS_ISSUED, $expired->fresh()->status);

        [$revoked, $revokedCode] = $this->issueInvitation($period, ['status' => PrestasiInvitation::STATUS_REVOKED]);
        $this->post(route('invitation.register.store'), $this->payload('3573010101190006', $revokedCode))
            ->assertSessionHasErrors(['nik']);

        $this->assertSame(0, Registration::query()->count());
    }

    public function test_cross_nik_replay_is_rejected(): void
    {
        $period = $this->prestasiPeriod();
        [$invitation, $code] = $this->issueInvitation($period);

        $this->post(route('invitation.register.store'), $this->payload('3573010101190007', $code))
            ->assertRedirect(route('activation.form'));

        // Different NIK reusing the same code must fail closed.
        $this->post(route('invitation.register.store'), $this->payload('3573010101190008', $code, 'Calon Lain'))
            ->assertSessionHasErrors(['nik']);

        $this->assertSame(1, Registration::query()->count());
        $this->assertSame(1, User::query()->whereNotNull('nik_lookup_hash')->count());
        $this->assertSame($invitation->id, PrestasiInvitation::query()->firstOrFail()->id);
        $this->assertSame(
            NikManager::hash('3573010101190007'),
            PrestasiInvitation::query()->firstOrFail()->nik_hash,
        );
    }

    public function test_pending_recovery_with_same_code_is_idempotent_and_keeps_one_reservation(): void
    {
        $period = $this->prestasiPeriod();
        [$invitation, $code] = $this->issueInvitation($period);

        $payload = $this->payload('3573010101190009', $code);

        $this->post(route('invitation.register.store'), $payload)->assertRedirect(route('activation.form'));
        $this->post(route('invitation.register.store'), $payload)->assertRedirect(route('activation.form'));

        $this->assertSame(1, Registration::query()->count());
        $this->assertSame(1, PrestasiInvitation::query()->count());
        $this->assertSame(PrestasiInvitation::STATUS_RESERVED, $invitation->fresh()->status);
    }

    public function test_pending_recovery_without_code_keeps_reservation_and_does_not_switch_pathway(): void
    {
        $period = $this->prestasiPeriod();
        [$invitation, $code] = $this->issueInvitation($period);

        $this->post(route('invitation.register.store'), $this->payload('3573010101190010', $code))
            ->assertRedirect(route('activation.form'));

        // Recovery without a code: no pathway switch, no second reservation.
        $this->post(route('register.store'), $this->payload('3573010101190010'))
            ->assertRedirect(route('activation.form'));

        $registration = Registration::query()->firstOrFail();
        $this->assertSame('prestasi', $registration->pathway);
        $this->assertSame(PrestasiInvitation::STATUS_RESERVED, $invitation->fresh()->status);
        $this->assertSame($registration->id, $invitation->fresh()->registration_id);
    }

    public function test_umum_pending_recovery_still_allowed_when_public_window_closed(): void
    {
        $period = $this->umumPeriod();
        $payload = $this->payload('3573010101190011');

        $this->post(route('register.store'), $payload)->assertRedirect(route('activation.form'));

        // Close the public window, then recover the pending registration.
        $period->update([
            'start_date' => now()->subDays(10),
            'end_date' => now()->subDay(),
        ]);

        $this->post(route('register.store'), $payload)->assertRedirect(route('activation.form'));
        $this->assertSame(1, Registration::query()->count());
    }

    public function test_pathway_field_is_not_mass_assignable(): void
    {
        $this->umumPeriod();

        $this->post(route('register.store'), $this->payload('3573010101190012') + ['pathway' => 'prestasi'])
            ->assertRedirect(route('activation.form'));

        $this->assertSame('umum', Registration::query()->firstOrFail()->pathway);
    }

    public function test_otp_activation_consumes_invitation_atomically(): void
    {
        $period = $this->prestasiPeriod();
        [$invitation, $code] = $this->issueInvitation($period);

        $this->post(route('invitation.register.store'), $this->payload('3573010101190013', $code))
            ->assertRedirect(route('activation.form'));

        $user = User::query()->whereNotNull('nik_lookup_hash')->firstOrFail();
        $otp = app(OtpService::class)->generateAndSend($user, OtpPurpose::ACTIVATION);

        $this->withSession(['activation_user_id' => $user->id])
            ->post(route('activation.verify'), ['otp' => $otp['plain_otp']])
            ->assertRedirect(route('activation.password_display'));

        $this->assertSame(AccountStatus::ACTIVE, $user->fresh()->account_status);
        $this->assertSame(PrestasiInvitation::STATUS_CONSUMED, $invitation->fresh()->status);
        $this->assertNotNull($invitation->fresh()->consumed_at);
    }

    public function test_revoked_after_reservation_blocks_activation_fail_closed(): void
    {
        $period = $this->prestasiPeriod();
        [$invitation, $code] = $this->issueInvitation($period);

        $this->post(route('invitation.register.store'), $this->payload('3573010101190014', $code))
            ->assertRedirect(route('activation.form'));

        $superadmin = User::query()->where('id', '!=', User::query()->max('id'))->first()
            ?? User::factory()->admin()->create();
        app(PrestasiInvitationService::class)->revoke($invitation, $superadmin);

        $user = User::query()->whereNotNull('nik_lookup_hash')->firstOrFail();

        try {
            app(CompleteApplicantActivationAction::class)->execute($user, 'RahasiaSekali2026!');
            $this->fail('Activation must be blocked when the reserved invitation is revoked.');
        } catch (InvalidArgumentException) {
            // expected
        }

        $this->assertSame(AccountStatus::PENDING_ACTIVATION, $user->fresh()->account_status);
        $this->assertSame(PrestasiInvitation::STATUS_REVOKED, $invitation->fresh()->status);
    }

    public function test_ptsp_redemption_consumes_invitation_atomically(): void
    {
        $period = $this->prestasiPeriod();
        [$invitation, $code] = $this->issueInvitation($period);

        $this->post(route('invitation.register.store'), $this->payload('3573010101190015', $code))
            ->assertRedirect(route('activation.form'));

        $user = User::query()->whereNotNull('nik_lookup_hash')->firstOrFail();
        $plainToken = bin2hex(random_bytes(32));

        PtspActivationToken::query()->create([
            'user_id' => $user->id,
            'issued_by' => $invitation->batch->created_by,
            'token_hash' => hash('sha256', $plainToken),
            'expires_at' => now()->addHour(),
            'identity_verified_at' => now(),
        ]);

        $this->post(route('ptsp.activation.redeem'), [
            'token' => $plainToken,
            'password_choice' => 'custom',
            'password' => 'KataSandiBaru2026!',
            'password_confirmation' => 'KataSandiBaru2026!',
        ])->assertRedirect(route('login'));

        $this->assertSame(AccountStatus::ACTIVE, $user->fresh()->account_status);
        $this->assertSame(PrestasiInvitation::STATUS_CONSUMED, $invitation->fresh()->status);
        $this->assertNotNull(PtspActivationToken::query()->firstOrFail()->consumed_at);
    }

    public function test_otp_activation_rolls_back_invitation_if_account_write_fails(): void
    {
        $period = $this->prestasiPeriod();
        [$invitation, $code] = $this->issueInvitation($period);
        $this->post(route('invitation.register.store'), $this->payload('3573010101190020', $code))->assertRedirect(route('activation.form'));
        $user = User::query()->whereNotNull('nik_lookup_hash')->firstOrFail();
        $otp = app(OtpService::class)->generateAndSend($user, OtpPurpose::ACTIVATION);
        User::updating(function (User $updated) use ($user): void {
            if ($updated->id === $user->id && $updated->isDirty('account_status') && $updated->account_status === AccountStatus::ACTIVE) {
                throw new \RuntimeException('Synthetic account write fault');
            }
        });
        $this->withSession(['activation_user_id' => $user->id])->post(route('activation.verify'), ['otp' => $otp['plain_otp']]);
        $this->assertSame(PrestasiInvitation::STATUS_RESERVED, $invitation->fresh()->status);
        $this->assertSame(AccountStatus::PENDING_ACTIVATION, $user->fresh()->account_status);
        $this->assertNull($user->fresh()->phone_verified_at);
    }

    public function test_closed_private_window_rejects_recovery_and_otp_even_with_unexpired_code(): void
    {
        $period = $this->prestasiPeriod();
        [$invitation, $code] = $this->issueInvitation($period);
        $this->post(route('invitation.register.store'), $this->payload('3573010101190021', $code))->assertRedirect(route('activation.form'));
        $user = User::query()->whereNotNull('nik_lookup_hash')->firstOrFail();
        $otp = app(OtpService::class)->generateAndSend($user, OtpPurpose::ACTIVATION);
        $period->forceFill(['prestasi_end_date' => now()->subMinute()])->save();
        $this->post(route('register.store'), $this->payload('3573010101190021'))->assertSessionHasErrors('nik');
        $this->withSession(['activation_user_id' => $user->id])->post(route('activation.verify'), ['otp' => $otp['plain_otp']])->assertRedirect(route('register'));
        $this->assertSame(PrestasiInvitation::STATUS_RESERVED, $invitation->fresh()->status);
        $this->assertSame(AccountStatus::PENDING_ACTIVATION, $user->fresh()->account_status);
        $this->assertNull($user->fresh()->phone_verified_at);
    }

    public function test_pending_recovery_rejects_different_invitation_without_database_error(): void
    {
        $period = $this->prestasiPeriod();
        [$first, $code] = $this->issueInvitation($period);
        [$second, $otherCode] = $this->issueInvitation($period);
        $this->post(route('invitation.register.store'), $this->payload('3573010101190022', $code))->assertRedirect(route('activation.form'));
        $this->post(route('invitation.register.store'), $this->payload('3573010101190022', $otherCode))->assertSessionHasErrors('nik');
        $this->assertSame(PrestasiInvitation::STATUS_RESERVED, $first->fresh()->status);
        $this->assertSame(PrestasiInvitation::STATUS_ISSUED, $second->fresh()->status);
        $this->assertDatabaseCount('registrations', 1);
    }

    public function test_invitation_code_is_never_flashed_or_persisted_in_plaintext(): void
    {
        $period = $this->prestasiPeriod();
        [, $code] = $this->issueInvitation($period);

        // Failure path: unknown code must not land in old input.
        $this->post(route('invitation.register.store'), $this->payload('3573010101190016', str_repeat('B', 32)));

        $oldInput = session('_old_input', []);
        $this->assertArrayNotHasKey('invitation_code', $oldInput);

        // Success path: the plaintext never persists.
        $this->post(route('invitation.register.store'), $this->payload('3573010101190017', $code))
            ->assertRedirect(route('activation.form'));

        $stored = PrestasiInvitation::query()->firstOrFail();
        $this->assertNotSame($code, $stored->token_hash);
        $this->assertSame(hash('sha256', $code), $stored->token_hash);
        $this->assertNotSame($code, $stored->code_encrypted);
        $this->assertStringNotContainsString($code, (string) $stored->code_encrypted);

        // Serialized models never expose the secret material.
        $serialized = $stored->toJson();
        $this->assertStringNotContainsString($code, $serialized);
        $this->assertStringNotContainsString($stored->token_hash, $serialized);
        $this->assertStringNotContainsString((string) $stored->code_encrypted, $serialized);
    }

    public function test_public_form_ignores_an_invitation_code(): void
    {
        $period = $this->prestasiPeriod();
        [$invitation, $code] = $this->issueInvitation($period);

        $this->post(route('register.store'), $this->payload('3573010101190030', $code))->assertSessionHasErrors('nik');

        $this->assertSame(PrestasiInvitation::STATUS_ISSUED, $invitation->fresh()->status);
        $this->assertDatabaseCount('registrations', 0);
    }

    public function test_invitation_page_requires_a_code_and_does_not_reveal_the_schedule(): void
    {
        $period = $this->prestasiPeriod();

        $this->get(route('invitation.register'))->assertOk()->assertSee('name="invitation_code"', false)
            ->assertDontSee($period->prestasi_end_date->translatedFormat('d F Y'));
        $this->post(route('invitation.register.store'), $this->payload('3573010101190031'))->assertSessionHasErrors('invitation_code');
        $this->postJson(route('invitation.check'), ['invitation_code' => str_repeat('A', 32)])
            ->assertUnprocessable()->assertExactJson(['message' => PrestasiInvitationService::GENERIC_REJECTION]);
        $this->postJson(route('invitation.check'), ['invitation_code' => ['x']])->assertUnprocessable();
    }

    public function test_code_holder_sees_the_schedule_before_it_starts_but_can_only_register_inside_it(): void
    {
        $this->travelTo('2027-02-01 09:00:00');
        $period = AdmissionPeriod::factory()->active()->create([
            'academic_year' => '2027/2028', 'start_date' => '2027-03-01 07:00:00', 'end_date' => '2027-03-31 15:00:00',
            'prestasi_start_date' => '2027-02-10 07:00:00', 'prestasi_end_date' => '2027-02-20 15:00:00',
        ]);
        [$invitation, $code] = $this->issueInvitation($period, ['expires_at' => '2027-02-20 15:00:00'], '2027-02-20 14:00:00');

        $this->postJson(route('invitation.check'), ['invitation_code' => $code])->assertOk()->assertExactJson([
            'open' => false, 'not_started' => true, 'academic_year' => '2027/2028',
            'starts_at' => 'Rabu, 10 Februari 2027, 07.00 WIB', 'ends_at' => 'Sabtu, 20 Februari 2027, 15.00 WIB',
        ]);
        $this->post(route('invitation.register.store'), $this->payload('3573010101190032', $code))->assertSessionHasErrors('nik');
        $this->assertDatabaseCount('registrations', 0);

        $this->travelTo('2027-02-10 07:00:00');
        $this->postJson(route('invitation.check'), ['invitation_code' => strtolower($code)])->assertOk()->assertJson(['open' => true]);
        $this->post(route('invitation.register.store'), $this->payload('3573010101190032', $code))->assertRedirect(route('activation.form'));
        $this->assertSame(PrestasiInvitation::STATUS_RESERVED, $invitation->fresh()->status);
    }
}
