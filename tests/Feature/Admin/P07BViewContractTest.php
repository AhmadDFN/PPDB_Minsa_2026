<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Actions\Registration\ApproveAndAssignQueueNumberAction;
use App\Actions\Registration\OpenRegistrationReopenAction;
use App\Enums\DocumentVerificationStatus;
use App\Models\User;
use App\Services\Registration\RegistrationEditService;
use App\Services\Registration\RegistrationReviewLeaseService;
use Database\Seeders\RoleAndPermissionSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\P07ReadyRegistration;
use Tests\TestCase;

/** Actual integrated routes, view data and review leases. */
class P07BViewContractTest extends TestCase
{
    use P07ReadyRegistration, RefreshDatabase;

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        @$dom->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($dom);
    }

    public function test_review_controls_follow_render_contract_and_hide_other_owners_generation(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $admin = User::factory()->admin()->create();
        $admin->assignRole('admin_ppdb');
        Storage::fake('ppdb_private');
        $otherAdmin = User::factory()->admin()->create();
        $otherAdmin->assignRole('admin_ppdb');
        $owned = $this->readyRegistration();
        $other = $this->readyRegistration();
        $owned->documents()->update(['verification_status' => DocumentVerificationStatus::APPROVED]);
        $lease = app(RegistrationReviewLeaseService::class)->acquire($owned, $admin);
        app(RegistrationReviewLeaseService::class)->acquire($other, $otherAdmin);
        $generation = (string) $lease->generation;
        $response = $this->actingAs($admin)->get(route('admin.document-verification.index'))->assertOk();
        $xpath = $this->xpath($response->getContent());
        $this->assertSame(2, $xpath->query('//section[@data-review-card]')->length);
        $this->assertSame(1, $xpath->query('//section[@data-review-generation="'.$generation.'"]')->length);
        $forms = $xpath->query('//section[@data-review-generation="'.$generation.'"]//form[@data-review-mutation]');
        $this->assertSame(4, $forms->length);
        foreach ($forms as $form) {
            $this->assertSame(1, $xpath->query('.//input[@name="review_generation" and @value="'.$generation.'"]', $form)->length);
            $this->assertSame(1, $xpath->query('.//input[@name="_token"]', $form)->length);
        }
        $this->assertSame(0, $xpath->query('//section[@data-review-card and not(@data-review-generation)]//form[@data-review-mutation]')->length);
        $this->assertSame(2, $xpath->query('//section[@data-review-card and not(@data-review-generation)]//a[contains(@href,"/documents/")]')->length);
    }

    public function test_resubmit_render_binds_registration_and_revision_and_keeps_number(): void
    {
        Storage::fake('ppdb_private');
        $this->seed(RoleAndPermissionSeeder::class);
        $registration = $this->readyRegistration();
        $admin = User::factory()->admin()->create();
        $admin->assignRole('superadmin');
        $registration->documents()->update(['verification_status' => DocumentVerificationStatus::APPROVED]);
        $lease = app(RegistrationReviewLeaseService::class)->acquire($registration, $admin);
        $registration = app(ApproveAndAssignQueueNumberAction::class)->execute($registration, $admin, null, null, $lease->generation);
        $number = $registration->registration_number;
        $registration->admissionPeriod->update(['is_active' => false, 'status' => 'closed']);
        app(OpenRegistrationReopenAction::class)->execute($registration, $admin, 'Synthetic correction', now()->addHour()->toDateTimeString(), ['biodata']);
        $user = $registration->applicant->user;
        app(RegistrationEditService::class)->run($registration->applicant, $user, null, null, function () use ($registration) {
            $registration->applicant()->update(['full_name' => 'Synthetic correction']);
        }, section: 'biodata', expectedDataRevision: $registration->data_revision, expectedRegistrationId: $registration->id);
        $registration->refresh();
        $response = $this->actingAs($user)->get(route('applicant.registration.review'))->assertOk()
            ->assertSee('Kirim Ulang Pendaftaran')->assertSee('Nomor resmi tetap: '.$number);
        $xpath = $this->xpath($response->getContent());
        $form = $xpath->query('//form[@action="'.route('applicant.registration.submit').'"]')->item(0);
        $this->assertNotNull($form);
        $this->assertSame(1, $xpath->query('.//input[@name="registration_id" and @value="'.$registration->id.'"]', $form)->length);
        $this->assertSame(1, $xpath->query('.//input[@name="expected_data_revision" and @value="'.$registration->data_revision.'"]', $form)->length);
        $this->assertSame(1, $xpath->query('.//input[@name="_token"]', $form)->length);
    }
}
