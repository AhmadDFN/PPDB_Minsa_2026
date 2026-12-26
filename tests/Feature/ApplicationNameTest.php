<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Models\InterviewBatch;
use App\Models\Registration;
use App\Models\SystemSetting;
use App\Models\SystemSettingLog;
use App\Models\User;
use App\Notifications\AdminAccountPasswordNotification;
use App\Services\Authentication\Delivery\FonnteOtpDelivery;
use App\Services\Communication\CommunicationMessageTemplateService;
use App\Services\Communication\ScheduleNotificationService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ApplicationNameTest extends TestCase
{
    use RefreshDatabase;

    private const FULL_NAME = "SPMB MI Ma'arif & Uji";

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_superadmin_changes_both_names_and_only_changes_are_logged(): void
    {
        $superadmin = $this->superadmin();

        $this->actingAs($superadmin)->post(route('admin.settings.update'), [
            'institution_display_name' => self::FULL_NAME,
            'application_short_name' => '<b>SPMB</b>',
        ])->assertSessionHas('success');

        $this->assertSame(self::FULL_NAME, SystemSetting::getInstitutionName());
        $this->assertSame('SPMB', SystemSetting::getShortName());
        $this->assertSame(2, SystemSettingLog::query()->count());

        $this->actingAs($superadmin)->post(route('admin.settings.update'), [
            'institution_display_name' => self::FULL_NAME,
            'application_short_name' => 'PMB',
        ])->assertSessionHas('success');

        $this->assertSame('PMB', SystemSetting::getShortName());
        $this->assertSame(3, SystemSettingLog::query()->count());
    }

    public function test_short_name_must_be_short_and_not_empty(): void
    {
        foreach (['', 'P', '<b></b>', str_repeat('P', 21)] as $invalid) {
            $this->actingAs($this->superadmin())->post(route('admin.settings.update'), [
                'institution_display_name' => self::FULL_NAME,
                'application_short_name' => $invalid,
            ])->assertSessionHasErrors('application_short_name');
        }

        $this->assertSame('PPDBM', SystemSetting::getShortName());
        $this->assertSame('PPDBM MIN 1 KOTA MADIUN', SystemSetting::getInstitutionName());
    }

    public function test_every_page_follows_the_new_names(): void
    {
        $this->rename();

        foreach (['home', 'login', 'register', 'admin.login', 'password.request'] as $route) {
            $this->assertRenamed($this->get(route($route)), $route);
        }

        $applicant = Registration::factory()->create()->applicant->user;
        $applicant->forceFill(['account_status' => AccountStatus::ACTIVE, 'must_change_password' => false])->save();
        foreach (['applicant.dashboard', 'applicant.biodata.edit', 'applicant.address.edit', 'applicant.documents.index', 'applicant.registration.review'] as $route) {
            $this->assertRenamed($this->actingAs($applicant)->get(route($route)), $route);
        }

        $superadmin = $this->superadmin();
        foreach (['admin.dashboard', 'admin.applicants.index', 'admin.reports.index', 'admin.admission-periods.index', 'admin.annual-config.index', 'admin.audit-logs.index', 'admin.admin-users.create'] as $route) {
            $this->assertRenamed($this->actingAs($superadmin)->get(route($route)), $route);
        }

        $interviewer = User::factory()->admin()->create();
        $interviewer->assignRole('interviewer');
        $this->assertRenamed($this->actingAs($interviewer)->get(route('interview.index')), 'interview.index');
    }

    public function test_messages_follow_the_new_names_without_repeating_them(): void
    {
        $this->rename();
        $registration = Registration::factory()->create();
        $batch = InterviewBatch::factory()->create();
        $schedule = app(ScheduleNotificationService::class);

        $messages = [
            FonnteOtpDelivery::buildMessage('123456', 'activation', $registration->applicant->user),
            FonnteOtpDelivery::buildMessage('123456', 'password_reset'),
            FonnteOtpDelivery::buildTemporaryPasswordMessage('rahasia', '001'),
            FonnteOtpDelivery::buildTemporaryPasswordMessage('rahasia', '001', null, true),
            $schedule->renderMessage($registration, $batch, CommunicationMessageTemplateService::DOCUMENT_APPROVED_SCHEDULE),
            $schedule->renderMessage($registration, $batch, CommunicationMessageTemplateService::SCHEDULE_CHANGE),
        ];

        foreach ($messages as $message) {
            $this->assertStringStartsWith(self::FULL_NAME."\n", $message);
            $this->assertStringNotContainsString('PPDB', $message);
            $this->assertStringNotContainsString('SPMB SPMB', $message);
            $this->assertStringNotContainsString('{{', $message);
        }

        $mail = (new AdminAccountPasswordNotification('token'))->toMail($this->superadmin());
        $this->assertSame('Aktivasi akun Admin SPMB', $mail->subject);
    }

    public function test_faq_answers_follow_the_new_short_name(): void
    {
        $this->rename();

        $this->postJson(route('faq.answer'), ['question' => 'zonasi'])
            ->assertOk()
            ->assertSee('SPMB MIN 1 Kota Madiun tidak menerapkan sistem zonasi')
            ->assertDontSee('PPDBM');
    }

    private function rename(): void
    {
        SystemSetting::set('institution_display_name', self::FULL_NAME);
        SystemSetting::set('application_short_name', 'SPMB');
    }

    private function superadmin(): User
    {
        $user = User::factory()->admin()->create();
        $user->assignRole('superadmin');

        return $user;
    }

    private function assertRenamed(TestResponse $response, string $route): void
    {
        $response->assertOk();
        $html = (string) $response->getContent();
        preg_match('~<title[^>]*>(.*?)</title>~s', $html, $title);
        $this->assertStringContainsString('SPMB', $title[1], $route);
        $this->assertStringNotContainsString('&amp;amp;', $html, $route);
        $this->assertStringNotContainsString('&amp;#039;', $html, $route);

        // Teks persetujuan WhatsApp adalah catatan persetujuan, jadi tidak ikut berubah.
        $visible = str_replace('informasi pendaftaran PPDBM melalui WhatsApp', '', html_entity_decode($html));
        preg_match_all('/.{0,60}(?:PPDBM|PPDB Minsatama).{0,30}/', $visible, $leftovers);
        $this->assertSame([], $leftovers[0], $route);
    }
}
