<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AdmissionPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingPeriodCardTest extends TestCase
{
    use RefreshDatabase;

    public function test_period_card_shows_the_real_active_period(): void
    {
        AdmissionPeriod::factory()->active()->create([
            'name' => 'Periode Uji',
            'academic_year' => '2031/2032',
            'start_date' => '2031-01-10 00:00:00',
            'end_date' => '2031-02-15 23:59:59',
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Periode Uji')
            ->assertSee('2031/2032')
            ->assertDontSee('PPDB 2031/2032 dibuka')
            ->assertDontSee('Aisyah Humaira Putri');
    }

    public function test_period_card_has_an_honest_empty_state(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Belum ada periode aktif')
            ->assertDontSee('PPDB 2026/2027 dibuka')
            ->assertDontSee('Aisyah Humaira Putri');
    }

    public function test_landing_and_register_page_say_when_registration_is_not_open_yet(): void
    {
        $this->travelTo('2031-01-01 08:00:00');
        AdmissionPeriod::factory()->active()->create(['start_date' => '2031-01-10 00:00:00', 'end_date' => '2031-02-15 23:59:59']);

        $this->get(route('home'))->assertOk()
            ->assertSee('Pendaftaran dibuka 10 Januari 2031')
            ->assertDontSee('Periode Aktif')->assertDontSee('Daftar Jalur')->assertDontSee(route('register'));
        $this->get(route('register'))->assertOk()
            ->assertSee('Pendaftaran dibuka 10 Januari 2031.')->assertDontSee('name="invitation_code"', false)
            ->assertDontSee('data-registration-form', false)->assertDontSee('name="nik"', false)->assertSee(route('login'));
    }

    public function test_opening_hour_is_announced_and_the_form_appears_exactly_then(): void
    {
        AdmissionPeriod::factory()->active()->create(['start_date' => '2031-01-10 10:15:00', 'end_date' => '2031-02-15 23:59:59']);

        $this->travelTo('2031-01-10 10:14:59');
        $this->get(route('home'))->assertOk()->assertSee('Pendaftaran dibuka 10 Januari 2031 pukul 10.15 WIB');
        $this->get(route('register'))->assertOk()
            ->assertSee('Pendaftaran dibuka 10 Januari 2031 pukul 10.15 WIB.')
            ->assertDontSee('data-registration-form', false);

        $this->travelTo('2031-01-10 10:15:00');
        $this->get(route('register'))->assertOk()
            ->assertSee('data-registration-form', false)->assertDontSee('Pendaftaran dibuka');
    }

    public function test_register_page_has_no_form_without_an_active_period(): void
    {
        $this->get(route('register'))->assertOk()
            ->assertSee('Pendaftaran belum dibuka.')->assertDontSee('data-registration-form', false);
    }

    public function test_landing_says_registration_is_closed_after_the_end_date(): void
    {
        $this->travelTo('2031-03-01 08:00:00');
        AdmissionPeriod::factory()->active()->create(['start_date' => '2031-01-10 00:00:00', 'end_date' => '2031-02-15 23:59:59']);

        $this->get(route('home'))->assertOk()->assertSee('Pendaftaran sudah ditutup')->assertDontSee(route('register'));
        // The form stays after closing because families with a pending account recover it here.
        $this->get(route('register'))->assertOk()->assertSee('Pendaftaran sudah ditutup')->assertSee('data-registration-form', false);
    }

    public function test_landing_offers_registration_while_the_period_is_open(): void
    {
        AdmissionPeriod::factory()->active()->create();

        $this->get(route('home'))->assertOk()->assertSee('Daftar Jalur Unggulan')->assertSee(route('register'))->assertSee('Periode Aktif');
        $this->get(route('register'))->assertOk()->assertDontSee('Pendaftaran sudah ditutup')->assertDontSee('Pendaftaran dibuka');
    }
}
