<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Applicant;
use Carbon\Carbon;
use Tests\TestCase;

class ApplicantAgeCalculationTest extends TestCase
{
    public function test_exact_birthday_calculation(): void
    {
        $applicant = new Applicant([
            'birth_date' => '2019-07-01',
        ]);

        $result = $applicant->calculateAgeAt('2026-07-01');

        $this->assertSame(7, $result['years']);
        $this->assertSame(0, $result['months']);
        $this->assertSame(0, $result['days']);
        $this->assertSame('7 tahun 0 bulan 0 hari', $result['formatted']);
    }

    public function test_age_with_years_months_and_days(): void
    {
        $applicant = new Applicant([
            'birth_date' => '2019-10-15',
        ]);

        $result = $applicant->calculateAgeAt('2026-07-01');

        $this->assertSame(6, $result['years']);
        $this->assertSame(8, $result['months']);
        $this->assertSame(16, $result['days']);
        $this->assertSame('6 tahun 8 bulan 16 hari', $result['formatted']);
    }

    public function test_leap_year_birthday_calculation(): void
    {
        $applicant = new Applicant([
            'birth_date' => '2020-02-29', // Leap day
        ]);

        $result = $applicant->calculateAgeAt('2026-07-01');

        $this->assertSame(6, $result['years']);
        $this->assertSame(4, $result['months']);
        $this->assertSame(2, $result['days']);
        $this->assertSame('6 tahun 4 bulan 2 hari', $result['formatted']);
    }

    public function test_future_birth_date_relative_to_reference_date(): void
    {
        $applicant = new Applicant([
            'birth_date' => '2027-01-01',
        ]);

        $result = $applicant->calculateAgeAt('2026-07-01');

        $this->assertSame(0, $result['years']);
        $this->assertSame(0, $result['months']);
        $this->assertSame(0, $result['days']);
        $this->assertSame('Belum lahir pada tanggal acuan', $result['formatted']);
    }

    public function test_birth_date_after_reference_date_is_not_misleading_zero(): void
    {
        $applicant = new Applicant([
            'birth_date' => '2027-12-15',
        ]);

        $result = $applicant->calculateAgeAt('2027-07-01');

        $this->assertSame('Belum lahir pada tanggal acuan', $result['formatted']);
    }

    public function test_null_birth_date_returns_default_unspecified(): void
    {
        $applicant = new Applicant([
            'birth_date' => null,
        ]);

        $result = $applicant->calculateAgeAt('2026-07-01');

        $this->assertSame(0, $result['years']);
        $this->assertSame(0, $result['months']);
        $this->assertSame(0, $result['days']);
        $this->assertSame('Belum ditentukan', $result['formatted']);
    }

    public function test_end_of_month_reference_date(): void
    {
        $applicant = new Applicant(['birth_date' => '2020-01-31']);

        $result = $applicant->calculateAgeAt('2026-07-31');

        $this->assertSame(6, $result['years']);
        $this->assertSame(6, $result['months']);
        $this->assertSame(0, $result['days']);
    }

    public function test_wib_day_change_uses_calendar_date_not_timestamp(): void
    {
        // 2026-06-30 23:30 WIB vs 2026-07-01 00:30 WIB: calendar date differs by one day.
        $applicant = new Applicant(['birth_date' => '2020-07-01']);

        $before = $applicant->calculateAgeAt(\Illuminate\Support\Carbon::parse('2026-06-30 23:30:00', 'Asia/Jakarta'));
        $after = $applicant->calculateAgeAt(\Illuminate\Support\Carbon::parse('2026-07-01 00:30:00', 'Asia/Jakarta'));

        // Exactly 6 years at the July 1 birthday, one day short before.
        $this->assertSame('5 tahun 11 bulan 29 hari', $before['formatted']);
        $this->assertSame('6 tahun 0 bulan 0 hari', $after['formatted']);
    }

    public function test_accepts_carbon_instance_as_reference_date(): void
    {
        $applicant = new Applicant([
            'birth_date' => '2020-05-10',
        ]);

        $carbonRef = Carbon::create(2026, 7, 1);
        $result = $applicant->calculateAgeAt($carbonRef);

        $this->assertSame(6, $result['years']);
        $this->assertSame(1, $result['months']);
        $this->assertSame(21, $result['days']);
    }
}
