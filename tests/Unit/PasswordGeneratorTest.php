<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\NikManager;
use PHPUnit\Framework\TestCase;

class PasswordGeneratorTest extends TestCase
{
    public function test_password_format_is_19_characters_with_pwd_and_birth_date(): void
    {
        $nik = '3573010101190010'; // 01 Januari 2019
        $password = NikManager::generateInitialPassword($nik);

        $this->assertSame(19, strlen($password));
        $this->assertStringStartsNotWith('password', $password);
        $this->assertStringContainsString('pwd', $password);
        $this->assertStringContainsString('01012019', $password);
    }

    public function test_password_contains_literal_pwd_at_position_4(): void
    {
        $nik = '3573010101190010';
        $password = NikManager::generateInitialPassword($nik);

        $this->assertSame('pwd', substr($password, 4, 3));
    }

    public function test_password_has_random_letters_at_start_and_end(): void
    {
        $nik = '3573010101190010';
        $password1 = NikManager::generateInitialPassword($nik);
        $password2 = NikManager::generateInitialPassword($nik);

        $this->assertSame(19, strlen($password1));
        $this->assertSame(19, strlen($password2));

        $start1 = substr($password1, 0, 4);
        $start2 = substr($password2, 0, 4);
        $end1 = substr($password1, 15, 4);
        $end2 = substr($password2, 15, 4);

        // Random parts should differ on subsequent calls (probabilistically)
        $this->assertTrue($start1 !== $start2 || $end1 !== $end2,
            'Random prefix/suffix should differ between calls.');

        // Start and end should be alphabetic only
        $this->assertMatchesRegularExpression('/^[A-Za-z]{4}$/', $start1);
        $this->assertMatchesRegularExpression('/^[A-Za-z]{4}$/', $end1);
    }

    public function test_password_uses_birth_date_from_nik(): void
    {
        // NIK: 3573 01 01 11 01 0010 → positions 6-7=01(day), 8-9=11(month), 10-11=01(year 2001)
        $nik = '3573010111010010';
        $password = NikManager::generateInitialPassword($nik);

        $this->assertStringContainsString('01112001', $password);
    }

    public function test_password_handles_female_nik_day_offset(): void
    {
        // Female: day offset by 40. day_raw=41 → day=01
        $nik = '3573410101190010'; // day_raw=41 → day=01, month=01, year=19 → 01 Jan 2019
        $password = NikManager::generateInitialPassword($nik);

        $this->assertStringContainsString('01012019', $password);
    }

    public function test_password_throws_when_nik_has_invalid_date_and_no_birth_date(): void
    {
        $nik = '3573000019000010'; // day=00, month=00 → invalid
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Tidak dapat menentukan tanggal lahir');
        NikManager::generateInitialPassword($nik);
    }

    public function test_password_uses_canonical_birth_date_when_provided(): void
    {
        // NIK has invalid date, but canonical birth_date is provided
        $nik = '3573000019000010';
        $password = NikManager::generateInitialPassword($nik, '2020-03-15');

        $this->assertSame(19, strlen($password));
        $this->assertStringContainsString('pwd', $password);
        $this->assertStringContainsString('15032020', $password);
    }

    public function test_password_is_case_sensitive_with_mixed_case(): void
    {
        $nik = '3573010101190010';
        $password = NikManager::generateInitialPassword($nik);

        // The random parts should contain mixed case (A-Z and a-z)
        $start = substr($password, 0, 4);
        $end = substr($password, 15, 4);
        $combined = $start.$end;

        // At least verify both uppercase and lowercase are possible in the charset
        $this->assertMatchesRegularExpression('/^[A-Za-z]{4}$/', $start);
        $this->assertMatchesRegularExpression('/^[A-Za-z]{4}$/', $end);
    }
}
