<?php

declare(strict_types=1);

namespace Tests\Feature\Applicant;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Enums\AdmissionPeriodStatus;
use App\Enums\RegistrationStatus;
use App\Models\AdmissionPeriod;
use App\Models\AdmissionPeriodProgram;
use App\Models\Applicant;
use App\Models\ApplicantAddress;
use App\Models\Program;
use App\Models\Registration;
use App\Models\User;
use App\Support\NikManager;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ApplicantFormGuideTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Applicant $applicant;

    private AdmissionPeriodProgram $periodProgram;

    private Registration $registration;

    protected function setUp(): void
    {
        parent::setUp();

        $nik = '3573000000000001';
        $this->user = User::factory()->create([
            'account_type' => AccountType::APPLICANT,
            'account_status' => AccountStatus::ACTIVE,
            'nik_lookup_hash' => NikManager::hash($nik),
            'nik_encrypted' => NikManager::encrypt($nik),
        ]);
        $this->applicant = Applicant::factory()->create([
            'user_id' => $this->user->id,
            'child_order' => null,
            'siblings_count' => null,
        ]);
        $period = AdmissionPeriod::factory()->create([
            'start_date' => now()->subDay(),
            'end_date' => now()->addWeek(),
            'status' => AdmissionPeriodStatus::ACTIVE,
            'is_active' => true,
        ]);
        $this->periodProgram = AdmissionPeriodProgram::factory()->create([
            'admission_period_id' => $period->id,
            'program_id' => Program::factory()->create(['code' => 'REGULER', 'is_active' => true])->id,
            'is_active' => true,
        ]);
        $this->registration = Registration::query()->create([
            'applicant_id' => $this->applicant->id,
            'admission_period_id' => $period->id,
            'admission_period_program_id' => $this->periodProgram->id,
            'status' => RegistrationStatus::DRAFT,
            'data_revision' => 1,
        ]);
    }

    /** @return array<string, array{string, int, string|null}> */
    public static function formPages(): array
    {
        return [
            'data anak' => ['applicant.biodata.edit', 1, 'Alamat'],
            'alamat' => ['applicant.address.edit', 2, 'Orang tua'],
            'orang tua' => ['applicant.parents.edit', 3, 'Sekolah asal'],
            'sekolah asal' => ['applicant.education.edit', 4, 'Program'],
            'program' => ['applicant.program.edit', 5, 'Berkas'],
            'berkas' => ['applicant.documents.index', 6, 'Periksa dan kirim'],
            'periksa' => ['applicant.registration.review', 7, null],
        ];
    }

    #[DataProvider('formPages')]
    public function test_every_form_page_shows_where_the_parent_is_and_what_comes_next(string $route, int $number, ?string $next): void
    {
        $page = $this->page($route);

        $this->assertSame(7, $page->query('//nav[contains(@class, "ap-steps")]/ol/li')->length);
        $this->assertSame((string) $number, $this->text($page, '//nav[contains(@class, "ap-steps")]/ol//a[@aria-current="step"]//*[@class="dot"]'));
        $this->assertStringContainsString("Langkah {$number} dari 7", $this->text($page, '//details[@class="fold"]/summary'));
        $this->assertStringContainsString('Siapkan sekarang', $this->text($page, '//ul[@class="tips"]'));
        $this->assertStringContainsString(
            $next === null ? 'Lengkapi dulu' : 'Sesudah ini '.$next,
            $this->text($page, '//ul[@class="tips"]/li[2]'),
        );
    }

    public function test_steps_are_ticked_by_completeness_instead_of_position(): void
    {
        ApplicantAddress::factory()->create(['applicant_id' => $this->applicant->id]);

        $page = $this->page('applicant.parents.edit');
        $statuses = array_map(
            fn ($item): string => $item->getAttribute('class'),
            iterator_to_array($page->query('//nav[contains(@class, "ap-steps")]/ol/li')),
        );

        $this->assertSame(['missing', 'done', 'current', 'todo', 'done'], array_slice($statuses, 0, 5));
    }

    public function test_submitted_registration_is_not_told_to_prepare_or_continue(): void
    {
        $this->registration->forceFill(['status' => RegistrationStatus::SUBMITTED, 'submitted_at' => now()])->save();

        $this->actingAs($this->user)->get(route('applicant.address.edit'))
            ->assertOk()
            ->assertSee('Pendaftaran sudah dikirim.')
            ->assertDontSee('Siapkan sekarang');
    }

    public function test_nisn_choice_sits_in_the_same_box_as_the_nisn_field(): void
    {
        $page = $this->page('applicant.biodata.edit');

        $this->assertSame(1, $page->query('//*[@id="nisn-box"]//input[@id="nisn"]')->length);
        $this->assertSame(1, $page->query('//*[@id="nisn-box"]//input[@id="nisn_unavailable"]')->length);
        $this->assertSame(2, $page->query('//*[@id="nisn-box"]//input')->length);
    }

    #[DataProvider('pagesWithErrors')]
    public function test_rejected_form_lists_what_to_fix_with_links(string $section, array $input, string $field, string $message): void
    {
        $page = route("applicant.{$section}.edit");

        $this->actingAs($this->user)->from($page)->followingRedirects()
            ->post(route("applicant.{$section}.update"), $input)
            ->assertOk()
            ->assertSee('id="form-error-summary"', false)
            ->assertSee('<a href="#'.$field.'">'.$message.'</a>', false);
    }

    /** @return array<string, array{string, array<string, string>, string, string}> */
    public static function pagesWithErrors(): array
    {
        return [
            'alamat' => ['address', ['address_line' => ''], 'address_line', 'Alamat jalan / dusun domisili tempat tinggal wajib diisi.'],
            'sekolah asal' => ['education', ['education_level' => 'none'], 'school_name', 'Nama sekolah / lembaga asal wajib diisi.'],
        ];
    }

    public function test_school_fields_stay_visible_for_a_child_without_preschool_because_they_are_still_required(): void
    {
        $page = $this->actingAs($this->user)->from(route('applicant.education.edit'))->followingRedirects()
            ->post(route('applicant.education.update'), ['education_level' => 'none']);
        $document = $this->parse($page->getContent());

        $this->assertSame(0, $document->query('//*[@id="school_name"]/ancestor::*[contains(concat(" ", @class, " "), " hidden ") or @hidden]')->length);
        $this->assertSame(0, $document->query('//*[@id="no-school-note"][@hidden]')->length);
    }

    public function test_saving_the_program_can_continue_to_the_documents_page(): void
    {
        $this->actingAs($this->user)->post(route('applicant.program.update'), [
            'admission_period_program_id' => $this->periodProgram->id,
            'nav_action' => 'next',
        ])->assertRedirect(route('applicant.documents.index'));
    }

    public function test_map_can_run_without_an_outside_tile_provider(): void
    {
        config(['ppdb.map.tile_url' => '']);

        $page = $this->page('applicant.address.edit');

        $this->assertSame('', $page->query('//*[@id="distance-locator"]')->item(0)->getAttribute('data-tile-url'));
        $this->assertStringEndsWith('maps/min1-madiun-campus.json', $page->query('//*[@id="distance-locator"]')->item(0)->getAttribute('data-map-url'));
    }

    public function test_every_regency_has_map_centers_inside_indonesia(): void
    {
        $handle = fopen(database_path('data/indonesia-regions/regencies.csv'), 'r');
        fgetcsv($handle, escape: '');
        $checked = 0;

        while (($row = fgetcsv($handle, escape: '')) !== false) {
            $points = json_decode((string) file_get_contents(public_path("maps/wilayah/{$row[0]}.json")), true, flags: JSON_THROW_ON_ERROR);
            $this->assertArrayHasKey($row[0], $points);
            foreach ($points as $code => [$latitude, $longitude]) {
                if ($latitude < -11.5 || $latitude > 6.5 || $longitude < 94.5 || $longitude > 141.5) {
                    $this->fail("Titik wilayah {$code} berada di luar Indonesia.");
                }
            }
            $checked++;
        }
        fclose($handle);

        $this->assertSame(514, $checked);
    }

    private function page(string $route): DOMXPath
    {
        return $this->parse($this->actingAs($this->user)->get(route($route))->assertOk()->getContent());
    }

    private function parse(string $html): DOMXPath
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }

    private function text(DOMXPath $page, string $query): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $page->query($query)->item(0)?->textContent ?? ''));
    }
}
