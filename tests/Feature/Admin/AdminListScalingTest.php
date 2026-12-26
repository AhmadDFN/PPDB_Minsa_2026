<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\DocumentVerificationStatus;
use App\Models\DocumentRequirement;
use App\Models\Registration;
use App\Models\User;
use App\Services\Document\DocumentRequirementService;
use App\Services\Registration\VerificationQueueService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\P07ReadyRegistration;
use Tests\TestCase;

class AdminListScalingTest extends TestCase
{
    use P07ReadyRegistration, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        Storage::fake('ppdb_private');
        $this->admin = User::factory()->admin()->create();
        $this->admin->assignRole('admin_ppdb');
    }

    private function approved(string $number): Registration
    {
        $registration = $this->readyRegistration();
        $registration->documents()->update(['verification_status' => DocumentVerificationStatus::APPROVED]);
        $registration->forceFill(['verified_at' => now(), 'registration_number' => $number])->save();

        return $registration;
    }

    private function queriesFor(string $url): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->admin)->get($url)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    /** @return array<string, array{string}> */
    public static function queuePages(): array
    {
        return ['dashboard' => ['admin.dashboard'], 'verification' => ['admin.document-verification.index']];
    }

    #[DataProvider('queuePages')]
    public function test_query_count_does_not_grow_with_the_number_of_registrations(string $route): void
    {
        $this->readyRegistration();
        $this->readyRegistration();
        $this->approved('280001');
        $this->queriesFor(route($route));
        $few = $this->queriesFor(route($route));

        foreach (range(2, 7) as $number) {
            $this->readyRegistration();
            $this->approved('28000'.$number);
        }

        $this->assertSame($few, $this->queriesFor(route($route)));
    }

    public function test_list_states_match_the_state_enforced_when_reviewing(): void
    {
        $this->readyRegistration();
        $this->approved('280001');
        $this->readyRegistration()->forceFill(['review_returned_at' => now()])->save();
        $this->readyRegistration()->documents()->update(['verification_status' => DocumentVerificationStatus::REVISION_REQUIRED]);
        $this->readyRegistration()->consent()->delete();
        $this->readyRegistration()->documents()->delete();
        $this->readyRegistration()->applicant->address()->delete();
        $undangan = $this->readyRegistration();
        Registration::query()->whereKey($undangan->id)->update(['pathway' => 'prestasi']);
        $drafted = $this->readyRegistration();
        DB::table('registration_section_drafts')->insert([
            'registration_id' => $drafted->id, 'section' => 'biodata', 'payload' => 'x', 'section_revision' => 1, 'base_revision' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $reopened = $this->approved('280002');
        $reopened->reopenWindows()->forceCreate([
            'registration_id' => $reopened->id, 'opened_by' => $this->admin->id, 'opened_at' => now(), 'expires_at' => now()->addHour(), 'reason' => 'Koreksi',
        ]);

        $queue = app(VerificationQueueService::class);
        $exact = Registration::query()->get()->mapWithKeys(fn (Registration $row): array => [$row->id => $queue->state($row)])->all();
        $this->app->forgetInstance(DocumentRequirementService::class);
        $queue = app(VerificationQueueService::class);
        $listed = $queue->openStates(null)['states'];

        $this->assertSame($exact, collect($exact)->map(fn (string $state, int $id): string => $listed[$id] ?? 'completed')->all());
        $this->assertSame($exact, $queue->loadForList(Registration::query())->mapWithKeys(fn (Registration $row): array => [$row->id => $queue->state($row)])->all());
        $this->assertEqualsCanonicalizing(['ready', 'correction', 'blocked', 'completed'], array_values(array_unique($exact)));
    }

    public function test_staff_choose_rows_per_page_and_the_choice_is_remembered(): void
    {
        foreach (range(1, 21) as $ignored) {
            $this->readyRegistration();
        }
        $this->actingAs($this->admin);

        foreach (['admin.applicants.index', 'admin.document-verification.index'] as $route) {
            $this->assertCount(20, $this->get(route($route, ['per_page' => 20]))->assertOk()->viewData('registrations'));
            $this->assertCount(1, $this->get(route($route, ['page' => 2]))->assertOk()->viewData('registrations'));
        }

        $this->assertCount(21, $this->get(route('admin.applicants.index', ['per_page' => 50]))->viewData('registrations'));
        $this->assertCount(21, $this->get(route('admin.document-verification.index'))->viewData('registrations'));
        $this->assertSame(50, $this->get(route('admin.applicants.index', ['per_page' => 9999]))->viewData('registrations')->perPage());
    }

    public function test_applicant_tabs_count_within_the_other_filters(): void
    {
        $ready = $this->readyRegistration();
        $approved = $this->approved('280001');
        $draft = $this->readyRegistration();
        Registration::query()->whereKey($draft->id)->update(['status' => 'DRAFT', 'submitted_at' => null]);
        Registration::query()->whereKey($approved->id)->update(['pathway' => 'prestasi']);
        $this->actingAs($this->admin);

        $all = $this->get(route('admin.applicants.index', ['status' => 'UNVERIFIED']))->assertOk();
        $this->assertSame(['' => 3, 'SUBMITTED' => 2, 'UNVERIFIED' => 1, 'VERIFIED' => 1, 'DRAFT' => 1], $all->viewData('statusCounts'));
        $this->assertSame([$ready->id], $all->viewData('registrations')->pluck('id')->all());

        $undangan = $this->get(route('admin.applicants.index', ['pathway' => 'prestasi']))->assertOk();
        $this->assertSame([$approved->id], $undangan->viewData('registrations')->pluck('id')->all());
        $this->assertSame(1, $undangan->viewData('statusCounts')['']);
    }

    public function test_verification_starts_at_the_running_period_and_can_show_every_period(): void
    {
        $current = $this->readyRegistration();
        $old = $this->readyRegistration();
        $period = $old->admissionPeriod->replicate(['active_slot'])->fill(['name' => 'Periode lama', 'academic_year' => '2020/2021', 'is_active' => false]);
        $period->save();
        Registration::query()->whereKey($old->id)->update(['admission_period_id' => $period->id]);
        $this->actingAs($this->admin);
        $ids = fn (array $query): array => $this->get(route('admin.document-verification.index', $query))->assertOk()
            ->viewData('registrations')->pluck('id')->sort()->values()->all();

        $this->assertSame([$current->id], $ids([]));
        $this->assertSame([$current->id, $old->id], $ids(['period_id' => 'all']));
        $this->assertSame([$old->id], $ids(['registration_id' => $old->id]));
    }

    public function test_requirement_added_after_approval_moves_the_registration_out_of_completed(): void
    {
        $approved = $this->approved('280001');
        DocumentRequirement::factory()->create(['admission_period_id' => $approved->admission_period_id, 'program_id' => null, 'is_required' => true, 'code' => 'SURAT_BARU']);

        $response = $this->actingAs($this->admin)->get(route('admin.document-verification.index', ['queue' => 'blocked']))->assertOk();

        $this->assertSame([$approved->id], $response->viewData('registrations')->pluck('id')->all());
        $this->assertSame(0, $response->viewData('queueCounts')['completed']);
        $this->assertSame(0, $response->viewData('summary')['complete']);
    }

    public function test_earlier_registration_in_a_sibling_period_stays_visible_by_default(): void
    {
        $current = $this->readyRegistration();
        $earlier = $this->readyRegistration();
        $sibling = $earlier->admissionPeriod->replicate(['active_slot'])->fill(['name' => 'Gelombang 1', 'is_active' => false]);
        $sibling->save();
        Registration::query()->whereKey($earlier->id)->update(['admission_period_id' => $sibling->id]);

        $response = $this->actingAs($this->admin)->get(route('admin.document-verification.index'))->assertOk();

        $this->assertEqualsCanonicalizing([$current->id, $earlier->id], $response->viewData('registrations')->pluck('id')->all());
    }

    public function test_malformed_filters_are_ignored(): void
    {
        $this->readyRegistration();
        $this->admin->syncRoles('superadmin');
        $this->actingAs($this->admin);
        $query = ['search' => ['x'], 'status' => ['x'], 'queue' => ['x'], 'verification_status' => ['x'], 'period_id' => '', 'per_page' => ['x']];

        foreach (['admin.applicants.index', 'admin.document-verification.index', 'admin.registrations.index', 'admin.interview-scheduling.index'] as $route) {
            $this->assertCount($route === 'admin.interview-scheduling.index' ? 0 : 1, $this->get(route($route, $query))->assertOk()->viewData('registrations'));
        }
    }
}
