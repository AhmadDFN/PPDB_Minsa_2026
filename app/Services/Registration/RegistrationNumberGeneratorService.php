<?php

declare(strict_types=1);

namespace App\Services\Registration;

use App\Models\AdmissionPeriod;
use App\Models\AdmissionPeriodProgram;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RegistrationNumberGeneratorService
{
    /** Owner decision, 26 Dec 2026: at most 100 Undangan children; Umum starts right after them. */
    public const INVITATION_LAST_SEQUENCE = 100;

    /**
     * Generate 5-digit YYNNN registration number for an admission period.
     * Sequence runs together across all programs (Reguler & Unggulan) for each intake year.
     * Starts at 001 and maxes out at 999.
     *
     * @throws RuntimeException
     */
    public function generateForPeriod(AdmissionPeriod $period): string
    {
        $intakeYear = $this->extractIntakeYear($period);

        DB::table('yearly_registration_sequences')->insertOrIgnore([
            'intake_year' => $intakeYear,
            'last_sequence' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        /** @var object{id: int, intake_year: string, last_sequence: int}|null $sequence */
        $sequence = DB::table('yearly_registration_sequences')
            ->where('intake_year', $intakeYear)
            ->lockForUpdate()
            ->first();

        if ($sequence === null) {
            throw new RuntimeException('Urutan nomor pendaftaran tidak dapat dikunci.');
        }

        $nextSequence = (int) $sequence->last_sequence + 1;
        if ($nextSequence > 999) {
            throw new RuntimeException('Urutan nomor pendaftaran telah mencapai batas maksimal (999). Silakan hubungi panitia '.SystemSetting::getShortName().'.');
        }

        DB::table('yearly_registration_sequences')
            ->where('id', $sequence->id)
            ->update([
                'last_sequence' => $nextSequence,
                'updated_at' => now(),
            ]);

        $formattedNumber = $intakeYear.str_pad((string) $nextSequence, 3, '0', STR_PAD_LEFT);

        return $formattedNumber;
    }

    /**
     * Generate the 6-digit YYNNNN queue and registration number, e.g. '280101'.
     *
     * Undangan (pathway 'prestasi') uses 0001-0100 and Umum starts at 0101, each
     * counted separately for the intake year and shared by all programs.
     *
     * @return array{queue_sequence: int, registration_number: string}
     *
     * @throws RuntimeException
     */
    public function generateQueueNumber(AdmissionPeriod $period, string $pathway): array
    {
        [$counter, $first, $last] = match ($pathway) {
            'prestasi' => ['last_invitation_sequence', 1, self::INVITATION_LAST_SEQUENCE],
            'umum' => ['last_sequence', self::INVITATION_LAST_SEQUENCE + 1, 9999],
            default => throw new RuntimeException('Jalur pendaftaran tidak dikenal untuk penerbitan nomor resmi.'),
        };

        $year = trim((string) $period->academic_year);
        if (preg_match('/\\A(\\d{4})[\\/\\-](\\d{4})\\z/', $year, $parts) !== 1 || (int) $parts[2] !== (int) $parts[1] + 1) {
            throw new RuntimeException('Tahun ajaran tidak valid untuk penerbitan nomor resmi.');
        }
        $intakeYear = substr($parts[2], -2);

        DB::table('yearly_registration_sequences')->insertOrIgnore([
            'intake_year' => $intakeYear,
            'last_sequence' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        /** @var object{id: int, last_sequence: int, last_invitation_sequence: int}|null $sequence */
        $sequence = DB::table('yearly_registration_sequences')
            ->where('intake_year', $intakeYear)
            ->lockForUpdate()
            ->first();

        if ($sequence === null) {
            throw new RuntimeException('Urutan nomor antrean pendaftaran tidak dapat dikunci.');
        }

        $issued = DB::table('registrations')->where('registration_number', 'like', $intakeYear.'____');
        $rangeStart = $intakeYear.str_pad((string) $first, 4, '0', STR_PAD_LEFT);
        $rangeEnd = $intakeYear.str_pad((string) $last, 4, '0', STR_PAD_LEFT);
        $highestIssuedNumber = (clone $issued)->max('registration_number');
        if ($highestIssuedNumber !== null && ! ctype_digit((string) $highestIssuedNumber)) {
            throw new RuntimeException('Nomor pendaftaran yang sudah terbit perlu diperiksa sebelum menerbitkan nomor baru.');
        }

        $highestInRange = (clone $issued)->whereBetween('registration_number', [$rangeStart, $rangeEnd])->max('registration_number');
        $highestQueueSequence = (clone $issued)->whereBetween('queue_sequence', [$first, $last])->max('queue_sequence');
        $nextSequence = max(
            $first - 1,
            (int) $sequence->{$counter},
            $highestInRange === null ? 0 : (int) substr((string) $highestInRange, 2),
            (int) $highestQueueSequence,
        ) + 1;
        if ($nextSequence > $last) {
            throw new RuntimeException($pathway === 'prestasi'
                ? 'Nomor Jalur Undangan sudah habis (maksimal '.self::INVITATION_LAST_SEQUENCE.'). Silakan hubungi administrator.'
                : 'Urutan nomor antrean telah mencapai batas maksimal (9999). Silakan hubungi administrator.');
        }

        DB::table('yearly_registration_sequences')
            ->where('id', $sequence->id)
            ->update([
                $counter => $nextSequence,
                'updated_at' => now(),
            ]);

        return [
            'queue_sequence' => $nextSequence,
            'registration_number' => $intakeYear.str_pad((string) $nextSequence, 4, '0', STR_PAD_LEFT),
        ];
    }

    /**
     * Extract 2-digit intake year prefix from an admission period.
     * For example, '2026/2027' produces prefix '27'.
     */
    public function extractIntakeYear(AdmissionPeriod $period): string
    {
        $academicYear = trim((string) $period->academic_year);

        if ($academicYear === '') {
            return date('y');
        }

        $parts = preg_split('[/\\-]', $academicYear);
        $targetYear = ! empty($parts) ? (string) end($parts) : (string) date('Y');
        $cleanDigits = preg_replace('/\D/', '', $targetYear) ?? '';

        if (strlen($cleanDigits) >= 2) {
            return substr($cleanDigits, -2);
        }

        return date('y');
    }

    /**
     * Legacy generator method for backwards compatibility with existing multi-token format.
     */
    public function next(AdmissionPeriodProgram $periodProgram): string
    {
        $periodProgram->loadMissing(['admissionPeriod', 'program']);

        $prefix = trim((string) config('ppdb.registration.number_prefix'));
        $academicYearValue = trim((string) $periodProgram->admissionPeriod?->academic_year);
        $academicYear = str_replace('/', '-', $academicYearValue);
        $programCode = strtoupper(trim((string) $periodProgram->program?->code));
        $allowedProgramCodes = config('ppdb.registration.program_codes', []);
        $format = (string) config('ppdb.registration.number_format');
        $padding = (int) config('ppdb.registration.sequence_padding', 5);
        $tokens = ['{prefix}', '{academic_year}', '{program_code}', '{sequence}'];

        if (
            $prefix === ''
            || preg_match('/\A[A-Za-z0-9-]+\z/', $prefix) !== 1
            || preg_match('/\A\d{4}-\d{4}\z/', $academicYear) !== 1
            || preg_match('/\A[A-Z0-9-]+\z/', $programCode) !== 1
            || ! in_array($programCode, $allowedProgramCodes, true)
            || $padding !== 5
            || collect($tokens)->contains(fn (string $token): bool => substr_count($format, $token) !== 1)
        ) {
            throw new RuntimeException('Konfigurasi nomor pendaftaran atau program tidak valid.');
        }

        DB::table('registration_number_sequences')->insertOrIgnore([
            'academic_year' => $academicYear,
            'program_id' => $periodProgram->program_id,
            'last_sequence' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $sequence = DB::table('registration_number_sequences')
            ->where('academic_year', $academicYear)
            ->where('program_id', $periodProgram->program_id)
            ->lockForUpdate()
            ->first();

        if ($sequence === null) {
            throw new RuntimeException('Urutan nomor pendaftaran tidak dapat dikunci.');
        }

        $nextSequence = (int) $sequence->last_sequence + 1;
        if ($nextSequence > 99999) {
            throw new RuntimeException('Urutan nomor pendaftaran telah mencapai batas lima digit.');
        }

        DB::table('registration_number_sequences')
            ->where('id', $sequence->id)
            ->update([
                'last_sequence' => $nextSequence,
                'updated_at' => now(),
            ]);

        $number = strtr($format, [
            '{prefix}' => $prefix,
            '{academic_year}' => $academicYear,
            '{program_code}' => $programCode,
            '{sequence}' => str_pad((string) $nextSequence, $padding, '0', STR_PAD_LEFT),
        ]);

        if (strlen($number) > 50) {
            throw new RuntimeException('Nomor pendaftaran melebihi panjang maksimum yang diizinkan.');
        }

        return $number;
    }
}
