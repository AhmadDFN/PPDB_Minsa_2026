<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\DocumentVerificationStatus;
use App\Models\AdminConfigurationAuditLog;
use App\Models\Registration;
use App\Models\RegistrationDocument;
use App\Models\RegistrationReviewLease;
use App\Models\User;
use App\Services\AdminConfigurationAuditService;
use App\Services\Registration\RegistrationReviewLeaseService;
use App\Services\Registration\VerificationQueueService;
use Carbon\Carbon;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\P07ReadyRegistration;
use Tests\Support\UploadPdfFixture;
use Tests\TestCase;

class RegistrationReviewLeaseTest extends TestCase
{
    use P07ReadyRegistration, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        Storage::fake('ppdb_private');
    }

    public function test_acquire_creates_lease_and_idempotent_reacquire_keeps_generation(): void
    {
        $admin = $this->admin();
        $registration = $this->readyRegistration();

        $first = $this->actingAs($admin)->post($this->leaseUrl($registration, 'acquire'));
        $first->assertRedirect();
        $lease = RegistrationReviewLease::query()->where('registration_id', $registration->id)->firstOrFail();
        $this->assertSame(1, $lease->generation);
        $this->assertSame($admin->id, $lease->owner_user_id);
        $this->assertTrue($lease->expires_at->isFuture());

        $this->actingAs($admin)->post($this->leaseUrl($registration, 'acquire'))->assertRedirect();
        $lease->refresh();
        $this->assertSame(1, $lease->generation, 'Own active reacquire must keep the same generation.');
    }

    public function test_two_reviewers_conflict_second_acquire_denied(): void
    {
        $first = $this->admin();
        $second = $this->admin();
        $registration = $this->readyRegistration();

        $this->actingAs($first)->post($this->leaseUrl($registration, 'acquire'))->assertRedirect();

        $this->actingAs($second)->post($this->leaseUrl($registration, 'acquire'))->assertRedirect()->assertSessionHas('error');
        $lease = RegistrationReviewLease::query()->where('registration_id', $registration->id)->firstOrFail();
        $this->assertSame($first->id, $lease->owner_user_id);
    }

    public function test_expired_lease_cannot_heartbeat_or_be_mutated(): void
    {
        $admin = $this->admin();
        $registration = $this->readyRegistration();
        $lease = $this->acquireViaService($admin, $registration);
        $lease->forceFill(['expires_at' => now()->subMinute(), 'heartbeat_at' => now()->subMinute()])->save();

        $this->actingAs($admin)
            ->postJson($this->leaseUrl($registration, 'heartbeat'), ['review_generation' => $lease->generation])
            ->assertStatus(409);

        $lease->refresh();
        $this->assertTrue($lease->expires_at->isPast(), 'Heartbeat must not revive an expired lease.');
    }

    public function test_stale_generation_rejected_for_heartbeat_release_and_document_mutation(): void
    {
        $admin = $this->admin();
        $document = $this->documentFor($this->readyRegistration());
        $registration = $document->registration;
        $lease = $this->acquireViaService($admin, $registration);
        $staleGeneration = $lease->generation;
        $lease->forceFill(['generation' => $staleGeneration + 1, 'expires_at' => now()->addMinutes(15)])->save();

        $this->actingAs($admin)
            ->postJson($this->leaseUrl($registration, 'heartbeat'), ['review_generation' => $staleGeneration])
            ->assertStatus(409);
        $this->actingAs($admin)
            ->post($this->leaseUrl($registration, 'release'), ['review_generation' => $staleGeneration])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->actingAs($admin)
            ->post(route('admin.document-verification.approve', [$registration, $document]), [
                'review_generation' => $staleGeneration,
            ])
            ->assertRedirect()
            ->assertSessionHas('error');
        $document->refresh();
        $this->assertNotNull($document->verification_status, 'Approve without valid lease must not silently pass.');
        $this->assertSame('PENDING', $document->verification_status->value, 'Stale generation must not overwrite the document.');
    }

    public function test_document_mutation_without_lease_is_denied(): void
    {
        $admin = $this->admin();
        $document = $this->documentFor($this->readyRegistration());

        $this->actingAs($admin)
            ->post(route('admin.document-verification.approve', [$document->registration, $document]), [
                'review_generation' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('error');
        $document->refresh();
        $this->assertSame('PENDING', $document->verification_status->value);
    }

    public function test_nonowner_cannot_overwrite_document_or_release_foreign_lease(): void
    {
        $owner = $this->admin();
        $other = $this->admin();
        $document = $this->documentFor($this->readyRegistration());
        $registration = $document->registration;
        $lease = $this->acquireViaService($owner, $registration);

        $this->actingAs($other)
            ->post(route('admin.document-verification.approve', [$registration, $document]), [
                'review_generation' => $lease->generation,
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->actingAs($other)
            ->post($this->leaseUrl($registration, 'release'), ['review_generation' => $lease->generation])
            ->assertRedirect()
            ->assertSessionHas('error');

        $lease->refresh();
        $this->assertSame($owner->id, $lease->owner_user_id, 'Nonowner must not release the lease.');
        $document->refresh();
        $this->assertSame('PENDING', $document->verification_status->value, 'Nonowner must not mutate documents.');
    }

    public function test_release_by_owner_clears_lease_and_reacquire_rotates_generation(): void
    {
        $admin = $this->admin();
        $registration = $this->readyRegistration();
        $lease = $this->acquireViaService($admin, $registration);

        $this->actingAs($admin)
            ->post($this->leaseUrl($registration, 'release'), ['review_generation' => $lease->generation])
            ->assertRedirect()
            ->assertSessionHas('success');

        $lease->refresh();
        $this->assertNull($lease->owner_user_id);

        $this->actingAs($admin)->post($this->leaseUrl($registration, 'acquire'))->assertRedirect();
        $lease->refresh();
        $this->assertSame($admin->id, $lease->owner_user_id);
        $this->assertSame(2, $lease->generation, 'Reacquire after release must rotate the generation.');
    }

    public function test_force_release_requires_exact_single_role_superadmin_and_reason_with_audit(): void
    {
        $owner = $this->admin();
        $registration = $this->readyRegistration();
        $lease = $this->acquireViaService($owner, $registration);

        $mixed = User::factory()->admin()->create();
        $mixed->assignRole(['superadmin', 'admin_ppdb']);
        $this->actingAs($mixed)
            ->post($this->leaseUrl($registration, 'force-release'), ['reason' => 'darurat'])
            ->assertForbidden();

        $plain = User::factory()->create();
        $this->actingAs($plain)
            ->post($this->leaseUrl($registration, 'force-release'), ['reason' => 'darurat'])
            ->assertForbidden();

        $superadmin = User::factory()->admin()->create();
        $superadmin->assignRole('superadmin');
        $this->actingAs($superadmin)
            ->post($this->leaseUrl($registration, 'force-release'), [])
            ->assertSessionHasErrors('reason');
        $this->actingAs($superadmin)
            ->post($this->leaseUrl($registration, 'force-release'), ['reason' => str_repeat('x', 256)])
            ->assertSessionHasErrors('reason');

        $this->actingAs($superadmin)
            ->post($this->leaseUrl($registration, 'force-release'), ['reason' => 'Staf lupa menutup sesi'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $lease->refresh();
        $this->assertNull($lease->owner_user_id);
        $this->assertDatabaseHas('admin_configuration_audit_logs', [
            'entity_type' => 'registration_review_lease',
            'entity_id' => $lease->id,
            'action' => 'force_release',
            'user_id' => $superadmin->id,
        ]);
        $audit = AdminConfigurationAuditLog::query()
            ->where('entity_type', 'registration_review_lease')
            ->where('entity_id', $lease->id)
            ->where('action', 'force_release')
            ->firstOrFail();
        $this->assertSame($owner->id, $audit->before['owner_user_id']);
        $this->assertNull($audit->after['owner_user_id']);
        $this->assertSame($lease->generation, $audit->after['generation']);
        $this->assertSame('Staf lupa menutup sesi', $audit->after['reason']);
    }

    public function test_heartbeat_extends_lease_and_returns_json_contract(): void
    {
        $admin = $this->admin();
        $registration = $this->readyRegistration();
        $lease = $this->acquireViaService($admin, $registration);
        $beforeExpiry = $lease->expires_at->copy();

        $this->travel(30)->seconds();
        $response = $this->actingAs($admin)
            ->postJson($this->leaseUrl($registration, 'heartbeat'), ['review_generation' => $lease->generation]);

        $response->assertOk()
            ->assertJsonStructure(['generation', 'expires_at']);
        $this->assertSame($lease->generation, $response->json('generation'));
        $this->assertTrue(Carbon::parse($response->json('expires_at'))->isFuture());
        $lease->refresh();
        $this->assertTrue($lease->expires_at->greaterThan($beforeExpiry));
    }

    public function test_transaction_rollback_keeps_document_and_lease_intact(): void
    {
        $admin = $this->admin();
        $document = $this->documentFor($this->readyRegistration());
        $registration = $document->registration;
        $lease = $this->acquireViaService($admin, $registration);
        $this->mock(AdminConfigurationAuditService::class, function ($mock): void {
            $mock->shouldReceive('record')->andThrow(new \RuntimeException('audit down'));
        });

        $this->actingAs($admin)
            ->post(route('admin.document-verification.approve', [$registration, $document]), [
                'review_generation' => $lease->generation,
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $document->refresh();
        $this->assertSame('PENDING', $document->verification_status->value);
        $lease->refresh();
        $this->assertSame($admin->id, $lease->owner_user_id);
        $this->assertDatabaseMissing('registration_document_verifications', ['registration_document_id' => $document->id]);
    }

    public function test_index_orders_fifo_oldest_first_and_exposes_review_meta(): void
    {
        $admin = $this->admin();
        $older = $this->documentFor($this->readyRegistration(['submitted_at' => now()->subDays(2)]));
        $newer = $this->documentFor($this->readyRegistration(['submitted_at' => now()->subDay()]));

        $response = $this->actingAs($admin)->get(route('admin.document-verification.index'));

        $response->assertOk();
        $rows = $response->viewData('registrations')->getCollection();
        $this->assertSame([$older->registration->id, $newer->registration->id], $rows->pluck('id')->all(), 'Ready queue must be oldest submitted_at ASC then id ASC.');

        $meta = $response->viewData('reviewMeta');
        $this->assertArrayHasKey($older->registration->id, $meta);
        $this->assertNull($meta[$older->registration->id]['owner_name']);
        $this->assertTrue($meta[$older->registration->id]['can_acquire']);
        $this->assertFalse($meta[$older->registration->id]['can_mutate']);
    }

    public function test_index_review_meta_marks_owner_generation_and_booleans(): void
    {
        $owner = $this->admin();
        $other = $this->admin();
        $registration = $this->readyRegistration();
        $this->acquireViaService($owner, $registration);

        $ownerMeta = $this->actingAs($owner)->get(route('admin.document-verification.index'))->viewData('reviewMeta')[$registration->id];
        $this->assertSame($owner->name, $ownerMeta['owner_name']);
        $this->assertSame(1, $ownerMeta['generation']);
        $this->assertFalse($ownerMeta['can_acquire']);
        $this->assertTrue($ownerMeta['can_mutate']);
        $this->assertTrue($ownerMeta['can_release']);

        $otherMeta = $this->actingAs($other)->get(route('admin.document-verification.index'))->viewData('reviewMeta')[$registration->id];
        $this->assertSame($owner->name, $otherMeta['owner_name']);
        $this->assertNull($otherMeta['generation'], 'Generation is only visible to the current owner.');
        $this->assertFalse($otherMeta['can_mutate']);
    }

    public function test_readonly_preview_and_history_stay_accessible_without_lease(): void
    {
        $owner = $this->admin();
        $other = $this->admin();
        $document = $this->documentFor($this->readyRegistration());
        Storage::disk('ppdb_private')->put($document->file_path, '%PDF-test');
        $this->acquireViaService($owner, $document->registration);

        $this->actingAs($other)->get(route('admin.document-verification.preview', [$document->registration, $document]))->assertOk();
        $this->actingAs($other)->get(route('admin.document-verification.history', [$document->registration, $document]))->assertOk();
    }

    public function test_direct_post_without_generation_is_rejected(): void
    {
        $admin = $this->admin();
        $document = $this->documentFor($this->readyRegistration());

        $this->actingAs($admin)
            ->post(route('admin.document-verification.approve', [$document->registration, $document]))
            ->assertSessionHasErrors('review_generation');
    }

    public function test_approve_registration_requires_lease_and_clears_after_approval(): void
    {
        $admin = $this->admin();
        $registration = $this->readyRegistration();
        $this->documentFor($registration)->update(['verification_status' => DocumentVerificationStatus::APPROVED]);

        $this->actingAs($admin)
            ->post(route('admin.document-verification.approve-registration', [$registration]), ['review_generation' => 1])
            ->assertRedirect()
            ->assertSessionHas('error');

        $lease = $this->acquireViaService($admin, $registration);
        $this->actingAs($admin)
            ->post(route('admin.document-verification.approve-registration', [$registration]), ['review_generation' => $lease->generation])
            ->assertRedirect();

        $registration->refresh();
        $this->assertNotNull($registration->registration_number);
        $this->assertFalse(app(RegistrationReviewLeaseService::class)->hasActive($registration), 'Approval must clear the lease in the same transaction.');
        $this->actingAs($admin)
            ->post(route('admin.document-verification.approve-registration', [$registration]), ['review_generation' => $lease->generation])
            ->assertRedirect()
            ->assertSessionHas('success', function (string $message): bool {
                return str_contains($message, 'sudah');
            });
    }

    public function test_required_document_return_then_real_upload_and_resubmit_issues_number(): void
    {
        $registration = $this->readyRegistration();
        $owner = $this->admin();
        $other = $this->admin();
        $document = $registration->documents()->firstOrFail();
        $oldRevision = $registration->data_revision;
        $lease = $this->acquireViaService($owner, $registration);
        $this->actingAs($other)->post(route('admin.document-verification.revision', [$registration, $document]), [
            'review_generation' => $lease->generation, 'reason' => 'Synthetic wrong actor',
        ])->assertSessionHas('error');
        $this->actingAs($owner)->post(route('admin.document-verification.revision', [$registration, $document]), [
            'review_generation' => $lease->generation, 'reason' => 'Synthetic required correction',
        ])->assertSessionHas('success');
        $registration->refresh();
        $this->assertNotNull($registration->review_returned_at);
        $this->assertGreaterThan($oldRevision, $registration->data_revision);
        $this->assertNull($lease->fresh()->owner_user_id);
        $this->assertSame('correction', app(VerificationQueueService::class)->state($registration));
        $user = $registration->applicant->user;
        $this->actingAs($user)->get(route('applicant.registration.review'))->assertOk()->assertSee('Pendaftaran perlu dikirim ulang');
        $payload = ['registration_id' => $registration->id, 'expected_data_revision' => $registration->data_revision,
            'consent' => '1', 'consent_name' => 'Synthetic guardian'];
        $this->post(route('applicant.registration.submit'), $payload)->assertSessionHasErrors('registration');
        $this->post(route('applicant.documents.upload', $document->document_requirement_id), [
            'registration_id' => $registration->id, 'expected_data_revision' => $registration->fresh()->data_revision,
            'file' => UploadedFile::fake()->createWithContent('correction.pdf', UploadPdfFixture::bytes()),
        ])->assertSessionHas('success');
        $registration->refresh();
        $this->get(route('applicant.registration.review'))->assertOk()->assertSee('Kirim Ulang Pendaftaran');
        $this->post(route('applicant.registration.submit'), array_replace($payload, ['expected_data_revision' => $registration->data_revision]))->assertSessionHas('success');
        $registration->refresh();
        $newLease = $this->acquireViaService($other, $registration);
        $this->assertGreaterThan($lease->generation, $newLease->generation);
        $this->actingAs($owner)->post(route('admin.document-verification.approve', [$registration, $document]), [
            'review_generation' => $lease->generation,
        ])->assertSessionHas('error');
        $this->actingAs($other)->post(route('admin.document-verification.approve', [$registration, $document]), [
            'review_generation' => $newLease->generation,
        ])->assertSessionHas('success');
        $this->post(route('admin.document-verification.approve-registration', $registration), [
            'review_generation' => $newLease->generation,
        ])->assertSessionHas('success');
        $registration->refresh();
        $this->assertTrue($registration->isVerified());
        $this->assertSame('270101', $registration->registration_number);
        $this->assertNull($newLease->fresh()->owner_user_id);
        $this->assertDatabaseCount('registration_submission_snapshots', 2);
        $this->assertDatabaseCount('yearly_registration_sequences', 1);
        $this->post(route('admin.document-verification.approve-registration', $registration))->assertSessionHas('success');
        $this->assertSame('270101', $registration->fresh()->registration_number);
    }

    public function test_direct_service_and_http_reject_unauthorized_and_nonready_records(): void
    {
        $registration = $this->readyRegistration();
        $actor = $registration->applicant->user;
        try {
            app(RegistrationReviewLeaseService::class)->acquire($registration, $actor);
            $this->fail('Applicant acquired a lease.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $admin = $this->admin();
        $legacy = Registration::factory()->submitted()->create();
        $this->actingAs($admin)->postJson($this->leaseUrl($legacy, 'acquire'))->assertStatus(422);
        $this->assertDatabaseCount('registration_review_leases', 0);
    }

    private function leaseUrl(Registration $registration, string $action): string
    {
        return route("admin.document-verification.lease.{$action}", [$registration]);
    }

    private function admin(): User
    {
        $user = User::factory()->admin()->create();
        $user->assignRole('admin_ppdb');

        return $user;
    }

    private function acquireViaService(User $user, Registration $registration): RegistrationReviewLease
    {
        $service = app(RegistrationReviewLeaseService::class);

        return $service->acquire($registration, $user);
    }

    private function documentFor(Registration $registration): RegistrationDocument
    {
        return $registration->documents()->firstOrFail();
    }
}
