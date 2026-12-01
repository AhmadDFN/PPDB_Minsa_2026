<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\NikManager;
use Tests\TestCase;

class NikPasswordGenerationTest extends TestCase
{
    /**
     * Male NIK: digits 7-12 = 200399 → day=20, month=03, year=2019
     * Expected: password20Maret2019
     */
    public function test_male_nik_generates_correct_password(): void
    {
        $nik = '3577022003990001'; // day=20, month=03, yy=99→1999
        $password = NikManager::generatePasswordFromNik($nik);

        // yy=99 > 30 → 19yy = 1999
        $this->assertSame('password20Maret1999', $password);
    }

    /**
     * Female NIK: day offset by 40. NIK digits 7-8 = 60 → actual day = 60-40 = 20
     */
    public function test_female_nik_extracts_correct_day(): void
    {
        $nik = '3577026003990002'; // dayRaw=60 → day=20, month=03, yy=99→1999
        $password = NikManager::generatePasswordFromNik($nik);

        $this->assertSame('password20Maret1999', $password);
    }

    /**
     * Year <= 30 → 20yy (PPDB cohort born ~2019-2020)
     */
    public function test_year_2000s_interpretation(): void
    {
        // digits 7-12 = 150505 → day=15, month=05, yy=05→2005
        $nik = '3577021505050003';
        $password = NikManager::generatePasswordFromNik($nik);

        $this->assertSame('password15Mei2005', $password);
    }

    /**
     * All 12 month names in Indonesian
     */
    public function test_all_month_names(): void
    {
        $cases = [
            '3577020101010004' => 'password01Januari2001',
            '3577020102020005' => 'password01Februari2002',
            '3577020103030006' => 'password01Maret2003',
            '3577020104040007' => 'password01April2004',
            '3577020105050008' => 'password01Mei2005',
            '3577020106060009' => 'password01Juni2006',
            '3577020107070010' => 'password01Juli2007',
            '3577020108080011' => 'password01Agustus2008',
            '3577020109090012' => 'password01September2009',
            '3577020110100013' => 'password01Oktober2010',
            '3577020111110014' => 'password01November2011',
            '3577020112120015' => 'password01Desember2012',
        ];

        foreach ($cases as $nik => $expected) {
            $this->assertSame($expected, NikManager::generatePasswordFromNik((string) $nik), "Failed for NIK: $nik");
        }
    }

    /**
     * Invalid NIK (not 16 digits) falls back to random password starting with "password"
     */
    public function test_invalid_nik_falls_back_to_random_password(): void
    {
        $password = NikManager::generatePasswordFromNik('123');

        $this->assertStringStartsWith('password', $password);
        $this->assertGreaterThan(8, strlen($password));
    }

    /**
     * Day padding: single-digit day gets leading zero
     */
    public function test_single_digit_day_gets_leading_zero(): void
    {
        // digits 7-12 = 050303 → day=05, month=03, yy=03→2003
        $nik = '3577020503030016';
        $password = NikManager::generatePasswordFromNik($nik);

        $this->assertSame('password05Maret2003', $password);
    }
}
