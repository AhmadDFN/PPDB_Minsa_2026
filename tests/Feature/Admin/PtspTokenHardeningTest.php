<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Models\Applicant;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class PtspTokenHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        // Manual-code attempts are rate-limited per IP; reset between tests.
        RateLimiter::clear('ptsp-manual:127.0.0.1');
    }

    public function test_activation_token_never_appears_in_url_path_or_query_only_fragment(): void
    {
        $admin = $this->admin();
        $applicant = $this->applicant();

        $response = $this->actingAs($admin)->post(route('admin.applicants.ptsp-activation.issue', $applicant), [
            'identity_verified' => '1',
        ]);

        $url = (string) $response->json('activation_url');
        $fragment = parse_url($url, PHP_URL_FRAGMENT);
        $path = (string) parse_url($url, PHP_URL_PATH);
        $query = parse_url($url, PHP_URL_QUERY);

        $this->assertNotEmpty($fragment, 'Token must be carried in the URL fragment.');
        $this->assertSame(64, strlen((string) $fragment));
        $this->assertStringNotContainsString((string) $fragment, $path, 'Token must not appear in the URL path.');
        $this->assertNull($query, 'Token must not appear in the URL query string.');
        $this->assertSame('/aktivasi-ptsp', $path);
    }

    public function test_activation_page_ships_fragment_clearing_javascript(): void
    {
        $this->get(route('ptsp.activation.form'))
            ->assertOk()
            ->assertSee('history.replaceState')
            ->assertSee('ptsp-token');
    }

    public function test_activation_page_sets_no_store_and_no_referrer_headers(): void
    {
        $response = $this->get(route('ptsp.activation.form'));

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('no-referrer', (string) $response->headers->get('Referrer-Policy'));
    }

    public function test_manual_code_attempt_limiting_blocks_after_five_failures(): void
    {
        $admin = $this->admin();
        $applicant = $this->applicant();

        // Issue a real authorization so a record exists, then submit wrong codes.
        $this->actingAs($admin)->post(route('admin.applicants.ptsp-activation.issue', $applicant), [
            'identity_verified' => '1',
        ]);
        auth()->logout();

        $payload = [
            'manual_code' => 'WRONGCODE1234',
            'password_choice' => 'custom',
            'password' => 'ValidPassword2026!',
            'password_confirmation' => 'ValidPassword2026!',
        ];

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('ptsp.activation.redeem'), $payload)->assertNotFound();
        }

        // Sixth attempt is rate-limited rather than processed.
        $this->post(route('ptsp.activation.redeem'), $payload)->assertStatus(429);

        $this->assertSame(
            AccountStatus::PENDING_ACTIVATION,
            $applicant->user->fresh()->account_status,
            'Account must remain pending when manual code attempts are exhausted.'
        );
    }

    public function test_redeeming_via_link_invalidates_manual_code(): void
    {
        $admin = $this->admin();
        $applicant = $this->applicant();

        $response = $this->actingAs($admin)->post(route('admin.applicants.ptsp-activation.issue', $applicant), [
            'identity_verified' => '1',
        ]);
        $token = parse_url((string) $response->json('activation_url'), PHP_URL_FRAGMENT);
        $manualCode = (string) $response->json('manual_code');
        auth()->logout();

        // Redeem via the link token.
        $this->post(route('ptsp.activation.redeem'), [
            'token' => $token,
            'password_choice' => 'custom',
            'password' => 'AktivasiLewatLink2026!',
            'password_confirmation' => 'AktivasiLewatLink2026!',
        ])->assertRedirect(route('login'));

        $this->assertSame(AccountStatus::ACTIVE, $applicant->user->fresh()->account_status);

        // The manual code shares one authorization; it is now dead.
        $this->post(route('ptsp.activation.redeem'), [
            'manual_code' => $manualCode,
            'password_choice' => 'custom',
            'password' => 'AktivasiLewatManual2026!',
            'password_confirmation' => 'AktivasiLewatManual2026!',
        ])->assertNotFound();
    }

    public function test_redeeming_via_manual_code_invalidates_link(): void
    {
        $admin = $this->admin();
        $applicant = $this->applicant();

        $response = $this->actingAs($admin)->post(route('admin.applicants.ptsp-activation.issue', $applicant), [
            'identity_verified' => '1',
        ]);
        $token = parse_url((string) $response->json('activation_url'), PHP_URL_FRAGMENT);
        $manualCode = (string) $response->json('manual_code');
        auth()->logout();

        // Redeem via the manual code.
        $this->post(route('ptsp.activation.redeem'), [
            'manual_code' => $manualCode,
            'password_choice' => 'custom',
            'password' => 'AktivasiLewatManual2026!',
            'password_confirmation' => 'AktivasiLewatManual2026!',
        ])->assertRedirect(route('login'));

        $this->assertSame(AccountStatus::ACTIVE, $applicant->user->fresh()->account_status);
        $this->assertTrue(Hash::check('AktivasiLewatManual2026!', $applicant->user->fresh()->password));

        // The link token shares one authorization; it is now dead.
        $this->post(route('ptsp.activation.redeem'), [
            'token' => $token,
            'password_choice' => 'custom',
            'password' => 'AktivasiLewatLink2026!',
            'password_confirmation' => 'AktivasiLewatLink2026!',
        ])->assertNotFound();
    }

    public function test_reissue_invalidates_both_link_token_and_manual_code(): void
    {
        $admin = $this->admin();
        $applicant = $this->applicant();

        $first = $this->actingAs($admin)->post(route('admin.applicants.ptsp-activation.issue', $applicant), [
            'identity_verified' => '1',
        ]);
        $firstToken = parse_url((string) $first->json('activation_url'), PHP_URL_FRAGMENT);
        $firstCode = (string) $first->json('manual_code');

        // Reissue creates a fresh authorization and invalidates the prior one.
        $this->actingAs($admin)->post(route('admin.applicants.ptsp-activation.issue', $applicant), [
            'identity_verified' => '1',
        ]);
        auth()->logout();

        $this->post(route('ptsp.activation.redeem'), [
            'token' => $firstToken,
            'password_choice' => 'custom',
            'password' => 'TidakBerlakuLagi2026!',
            'password_confirmation' => 'TidakBerlakuLagi2026!',
        ])->assertNotFound();

        RateLimiter::clear('ptsp-manual:127.0.0.1');

        $this->post(route('ptsp.activation.redeem'), [
            'manual_code' => $firstCode,
            'password_choice' => 'custom',
            'password' => 'TidakBerlakuLagi2026!',
            'password_confirmation' => 'TidakBerlakuLagi2026!',
        ])->assertNotFound();

        $this->assertSame(AccountStatus::PENDING_ACTIVATION, $applicant->user->fresh()->account_status);
        $this->assertDatabaseCount('ptsp_activation_tokens', 2);
    }

    public function test_csrf_protection_required_on_redeem(): void
    {
        $admin = $this->admin();
        $applicant = $this->applicant();

        $response = $this->actingAs($admin)->post(route('admin.applicants.ptsp-activation.issue', $applicant), [
            'identity_verified' => '1',
        ]);
        $token = parse_url((string) $response->json('activation_url'), PHP_URL_FRAGMENT);
        auth()->logout();

        // CSRF verification is skipped while runningUnitTests() is true. Flip
        // the env binding so the middleware enforces the token, then POST
        // without a session CSRF token.
        $this->app->instance('env', 'production');

        try {
            $this->withSession([])
                ->post(route('ptsp.activation.redeem'), [
                    'token' => $token,
                    'password_choice' => 'custom',
                    'password' => 'ValidPassword2026!',
                    'password_confirmation' => 'ValidPassword2026!',
                ])->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_qr_code_generated_locally_as_svg_without_external_api(): void
    {
        $admin = $this->admin();
        $applicant = $this->applicant();

        $response = $this->actingAs($admin)->post(route('admin.applicants.ptsp-activation.issue', $applicant), [
            'identity_verified' => '1',
        ]);

        $qrSvg = (string) $response->json('qr_svg');

        $this->assertStringStartsWith('<?xml', $qrSvg);
        $this->assertStringContainsString('<svg', $qrSvg);
    }

    private function admin(): User
    {
        $user = User::factory()->create([
            'account_type' => AccountType::ADMIN,
            'account_status' => AccountStatus::ACTIVE,
        ]);
        $user->assignRole('admin_ppdb');

        return $user;
    }

    private function applicant(): Applicant
    {
        $user = User::factory()->create([
            'phone' => '081111111111',
            'account_type' => AccountType::APPLICANT,
            'account_status' => AccountStatus::PENDING_ACTIVATION,
        ]);

        return Applicant::factory()->create(['user_id' => $user->id]);
    }
}
