<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Models\AdminConfigurationAuditLog;
use App\Models\AdmissionPeriod;
use App\Models\Applicant;
use App\Models\PrestasiInvitation;
use App\Models\PrestasiInvitationBatch;
use App\Models\User;
use App\Services\Authentication\PrestasiInvitationService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/**
 * P06A: superadmin-only invitation batch management (create, reveal, revoke,
 * batch PDF) with audit trails that never expose token material.
 */
class PrestasiInvitationBatchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);

    }

    private function superadmin(): User
    {
        $user = User::factory()->admin()->create();
        $user->assignRole('superadmin');

        return $user;
    }

    private function staff(string $role): User
    {
        $user = User::factory()->admin()->create();
        $user->assignRole($role);

        return $user;
    }

    private function prestasiPeriod(): AdmissionPeriod
    {
        return AdmissionPeriod::factory()->active()->create([
            'start_date' => now()->addDays(5),
            'end_date' => now()->addDays(35),
            'prestasi_start_date' => now()->subDays(2),
            'prestasi_end_date' => now()->addDays(3),
        ]);
    }

    private function storePayload(int $periodId, array $overrides = []): array
    {
        return array_merge([
            'admission_period_id' => $periodId,
            'issuer_source' => 'tk_ra_paud_asal',
            'issuer_name' => 'TK Pertiwi Madiun',
            'count' => '3',
            'expires_at' => now()->addDays(2)->format('Y-m-d H:i:s'),
        ], $overrides);
    }

    public function test_superadmin_can_create_batch_and_codes_are_shown_once(): void
    {
        $admin = $this->superadmin();
        $period = $this->prestasiPeriod();

        $response = $this->actingAs($admin)->post(route('admin.prestasi-invitations.store'), $this->storePayload($period->id));

        $response->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $codes = $response->viewData('issuedCodes');
        $this->assertCount(3, $codes);
        foreach ($codes as $code) {
            $response->assertSee($code);
        }
        $index = $this->get(route('admin.prestasi-invitations.index'))->assertOk();
        foreach ($codes as $code) {
            $index->assertDontSee($code);
        }

        foreach (PrestasiInvitation::query()->get() as $invitation) {
            $this->assertContains($this->decryptCode($invitation), $codes);
            $this->assertSame(64, strlen($invitation->token_hash));
            $this->assertSame(PrestasiInvitation::STATUS_ISSUED, $invitation->status);
        }

        $this->assertSame(3, PrestasiInvitationBatch::query()->firstOrFail()->token_count);
    }

    private function decryptCode(PrestasiInvitation $invitation): string
    {
        return app(PrestasiInvitationService::class)->reveal($invitation);
    }

    public function test_batch_creation_validates_bounds_scope_and_expiry(): void
    {
        $admin = $this->superadmin();
        $period = $this->prestasiPeriod();

        // Count bounds.
        $this->actingAs($admin)->post(route('admin.prestasi-invitations.store'), $this->storePayload($period->id, ['count' => '0']))
            ->assertSessionHasErrors(['count']);
        $this->actingAs($admin)->post(route('admin.prestasi-invitations.store'), $this->storePayload($period->id, ['count' => '101']))
            ->assertSessionHasErrors(['count']);

        // Unknown issuer source.
        $this->actingAs($admin)->post(route('admin.prestasi-invitations.store'), $this->storePayload($period->id, ['issuer_source' => 'random_source']))
            ->assertSessionHasErrors(['issuer_source']);

        // Expiry beyond the private window end.
        $this->actingAs($admin)->post(route('admin.prestasi-invitations.store'), $this->storePayload($period->id, [
            'expires_at' => $period->prestasi_end_date->addDays(2)->format('Y-m-d H:i:s'),
        ]))->assertSessionHasErrors(['expires_at']);

        // Non-active period cannot mint invitations.
        $draft = AdmissionPeriod::factory()->create();
        $this->actingAs($admin)->post(route('admin.prestasi-invitations.store'), $this->storePayload($draft->id))
            ->assertSessionHasErrors(['admission_period_id']);

        $this->assertSame(0, PrestasiInvitation::query()->count());
    }

    public function test_batch_rejects_unconfigured_private_calendar_and_invalid_expiry(): void
    {
        $admin = $this->superadmin();
        $period = AdmissionPeriod::factory()->active()->create();
        $this->actingAs($admin)->post(route('admin.prestasi-invitations.store'), $this->storePayload($period->id))
            ->assertSessionHasErrors(['admission_period_id']);
        $period->forceFill(['start_date' => now()->addDays(5), 'end_date' => now()->addDays(20), 'prestasi_start_date' => now()->subDay(), 'prestasi_end_date' => now()->addDays(3)])->save();
        $this->post(route('admin.prestasi-invitations.store'), $this->storePayload($period->id, ['expires_at' => 'not-a-date']))
            ->assertSessionHasErrors(['expires_at']);
        $this->assertDatabaseCount('prestasi_invitations', 0);
    }

    public function test_only_exact_single_role_superadmin_can_manage_invitations(): void
    {
        $period = $this->prestasiPeriod();

        $this->post(route('admin.prestasi-invitations.store'), $this->storePayload($period->id))
            ->assertRedirect(route('admin.login'));

        $applicant = User::factory()->create([
            'account_type' => AccountType::APPLICANT,
            'account_status' => AccountStatus::ACTIVE,
        ]);
        Applicant::factory()->create(['user_id' => $applicant->id]);

        $this->actingAs($applicant)->post(route('admin.prestasi-invitations.store'), $this->storePayload($period->id))
            ->assertForbidden();
        $this->actingAs($applicant)->get(route('admin.prestasi-invitations.index'))
            ->assertForbidden();

        $this->actingAs($this->staff('admin_ppdb'))->post(route('admin.prestasi-invitations.store'), $this->storePayload($period->id))
            ->assertForbidden();

        $mixed = $this->staff('admin_ppdb');
        $mixed->assignRole('superadmin');
        $this->actingAs($mixed)->post(route('admin.prestasi-invitations.store'), $this->storePayload($period->id))
            ->assertForbidden();

        $this->assertSame(0, PrestasiInvitation::query()->count());

        // Exact single-role superadmin passes.
        $this->actingAs($this->superadmin())->post(route('admin.prestasi-invitations.store'), $this->storePayload($period->id))
            ->assertOk();
        $this->assertSame(3, PrestasiInvitation::query()->count());
    }

    public function test_reveal_shows_code_once_with_no_store_headers_and_audits_without_token(): void
    {
        $admin = $this->superadmin();
        $period = $this->prestasiPeriod();

        $generated = app(PrestasiInvitationService::class)->generateBatch(
            issuer: $admin,
            period: $period,
            issuerSource: 'min_1_kota_madiun',
            issuerName: 'MIN 1 Kota Madiun',
            count: 1,
            expiresAt: now()->addDay(),
        );
        $invitation = $generated['batch']->invitations()->firstOrFail();
        $code = $generated['codes'][0];

        $response = $this->actingAs($admin)->post(route('admin.prestasi-invitations.reveal', $invitation));

        $response->assertOk()->assertSee($code);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertTrue($response->headers->contains('Referrer-Policy', 'no-referrer'));

        $audits = AdminConfigurationAuditLog::query()
            ->where('entity_type', 'prestasi_invitation')
            ->where('action', 'prestasi_invitation_revealed')
            ->get();
        $this->assertSame(1, $audits->count());

        foreach ($audits as $audit) {
            $payload = json_encode($audit->toArray(), JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString($code, $payload);
            $this->assertStringNotContainsString($invitation->token_hash, $payload);
        }
    }

    public function test_revoke_marks_token_and_consumed_tokens_cannot_be_revoked(): void
    {
        $admin = $this->superadmin();
        $period = $this->prestasiPeriod();

        $generated = app(PrestasiInvitationService::class)->generateBatch(
            issuer: $admin,
            period: $period,
            issuerSource: 'tk_ra_paud_asal',
            issuerName: 'TK Pertiwi Madiun',
            count: 2,
            expiresAt: now()->addDay(),
        );

        [$first, $second] = $generated['batch']->invitations()->orderBy('id')->get()->all();

        $this->actingAs($admin)->post(route('admin.prestasi-invitations.revoke', $first))
            ->assertRedirect(route('admin.prestasi-invitations.index'))
            ->assertSessionHas('success');
        $this->assertSame(PrestasiInvitation::STATUS_REVOKED, $first->fresh()->status);

        // Second revoke attempt is a no-op with a neutral message.
        $this->actingAs($admin)->post(route('admin.prestasi-invitations.revoke', $first))
            ->assertRedirect(route('admin.prestasi-invitations.index'));
        $this->assertSame(PrestasiInvitation::STATUS_REVOKED, $first->fresh()->status);

        // Consumed tokens cannot be revoked.
        $second->forceFill(['status' => PrestasiInvitation::STATUS_CONSUMED, 'consumed_at' => now()])->save();
        $this->actingAs($admin)->post(route('admin.prestasi-invitations.revoke', $second))
            ->assertRedirect(route('admin.prestasi-invitations.index'));
        $this->assertSame(PrestasiInvitation::STATUS_CONSUMED, $second->fresh()->status);
    }

    public function test_batch_pdf_renders_active_invitations_with_qr(): void
    {
        $admin = $this->superadmin();
        $period = $this->prestasiPeriod();

        $generated = app(PrestasiInvitationService::class)->generateBatch(
            issuer: $admin,
            period: $period,
            issuerSource: 'tk_ra_paud_asal',
            issuerName: 'TK Pertiwi Madiun',
            count: 2,
            expiresAt: now()->addDay(),
        );
        $batch = $generated['batch'];

        $qrSources = [];
        View::composer('admin.prestasi-invitations.batch-pdf', function ($view) use (&$qrSources): void {
            $qrSources = array_column($view->getData()['rows'], 'qr');
        });

        $response = $this->actingAs($admin)->post(route('admin.prestasi-invitations.pdf', $batch));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        // DomPDF drops inline SVG, so each QR must be an image source.
        $this->assertCount(2, $qrSources);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $qrSources[0]);

        // Audit entry exists and leaks nothing.
        $payloads = AdminConfigurationAuditLog::query()
            ->where('entity_type', 'prestasi_invitation_batch')
            ->pluck('after')
            ->map(fn ($after) => json_encode($after));
        $this->assertTrue($payloads->contains(fn ($payload) => str_contains((string) $payload, '"rows":2')));
        foreach ($payloads as $payload) {
            foreach ($generated['codes'] as $code) {
                $this->assertStringNotContainsString($code, (string) $payload);
            }
        }
    }

    public function test_all_schools_share_one_hundred_places_and_unused_codes_give_theirs_back(): void
    {
        $period = $this->prestasiPeriod();
        $this->actingAs($this->superadmin());
        $this->post(route('admin.prestasi-invitations.store'), $this->storePayload($period->id, ['count' => '60']))->assertOk();
        $this->post(route('admin.prestasi-invitations.store'), $this->storePayload($period->id, ['count' => '41', 'issuer_name' => 'RA Lain']))
            ->assertSessionHasErrors(['count' => 'Kuota undangan 100 anak untuk semua sekolah. Sisa kuota: 40.']);
        $this->post(route('admin.prestasi-invitations.store'), $this->storePayload($period->id, ['count' => '40', 'issuer_name' => 'RA Lain']))
            ->assertOk()->assertSee('100 dari 100 undangan terpakai');

        [$revoked, $expired, $consumed] = PrestasiInvitation::query()->orderBy('id')->limit(3)->get()->all();
        $this->post(route('admin.prestasi-invitations.revoke', $revoked));
        $expired->forceFill(['expires_at' => now()->subMinute()])->save();
        $consumed->forceFill(['status' => PrestasiInvitation::STATUS_CONSUMED, 'consumed_at' => now(), 'expires_at' => now()->subMinute()])->save();

        $this->get(route('admin.prestasi-invitations.index'))->assertOk()
            ->assertSee('98 dari 100 undangan terpakai')
            ->assertSee('Belum dipakai')->assertSee('Sudah dipakai')->assertSee('Kedaluwarsa')->assertSee('Dicabut')
            ->assertDontSee('Prestasi');
        $this->post(route('admin.prestasi-invitations.store'), $this->storePayload($period->id, ['count' => '3']))->assertSessionHasErrors('count');
        $this->post(route('admin.prestasi-invitations.store'), $this->storePayload($period->id, ['count' => '2']))->assertOk();
    }
}
