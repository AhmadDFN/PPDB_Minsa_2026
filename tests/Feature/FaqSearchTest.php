<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AdmissionPeriod;
use App\Support\FaqSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FaqSearchTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('questionsWithAnswers')]
    public function test_parent_questions_find_the_right_answer_first(string $question, string $expectedId): void
    {
        $this->assertSame($expectedId, (new FaqSearch)->search($question)[0]['id'] ?? null);
    }

    /** @return array<string, array{string, string}> */
    public static function questionsWithAnswers(): array
    {
        $questions = [
            'KK akta kelahiran wajib' => 'dokumen',
            'Apakah anak dari kabupaten lain boleh mendaftar?' => 'luar-kota',
            'pendaftaran luar Kota Madiun' => 'luar-kota',
            'beda Program Unggulan dan Reguler' => 'beda-program',
            'kode OTP belum masuk' => 'otp-tidak-masuk',
            'Bagaimana kalau OTP sudah kedaluwarsa?' => 'otp-kedaluwarsa',
            'Saya lupa password' => 'lupa-sandi',
            'no hp ganti' => 'ganti-nomor',
            'PPDBM buka kapan?' => 'jadwal',
            'Berapa batas ukuran file KK?' => 'ukuran-berkas',
            'anak saya umur 5 tahun bisa daftar?' => 'usia',
            'foto anak pakai seragam TK' => 'foto',
            'kuota' => 'kuota',
            'periode PPDBM 2027/2028' => 'periode',
            'Saya tidak bisa daftar online, ke mana minta bantuan?' => 'datang-langsung',
        ];

        return array_map(fn (string $question): array => [$question, $questions[$question]], array_combine(array_keys($questions), array_keys($questions)));
    }

    #[DataProvider('questionsWithoutAnswers')]
    public function test_other_topics_and_the_private_invitation_pathway_are_not_answered(string $question): void
    {
        $this->assertSame([], (new FaqSearch)->search($question));
    }

    /** @return list<array{string}> */
    public static function questionsWithoutAnswers(): array
    {
        return [
            ['resep rendang'],
            ['Bagaimana cara mendaftar SMP negeri di Kota Madiun?'],
            ['Kapan jadwal jalur undangan dibuka?'],
            ['syarat jalur prestasi'],
            ['???'],
            ['yang di mana'],
        ];
    }

    public function test_answers_never_mention_the_private_pathway_and_have_unique_ids(): void
    {
        $faqs = json_decode((string) file_get_contents(database_path('data/faq-ppdbm.json')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertDoesNotMatchRegularExpression('/prestasi|undangan/i', (string) json_encode($faqs));
        $this->assertSame(count($faqs), count(array_unique(array_column($faqs, 'id'))));
    }

    public function test_homepage_shows_the_answer_with_live_values(): void
    {
        AdmissionPeriod::factory()->active()->create([
            'academic_year' => '2031/2032',
            'start_date' => now()->addYear()->startOfYear(),
            'end_date' => now()->addYear()->endOfYear(),
        ]);
        config(['ppdb.otp.expiry_minutes' => 7]);

        $this->get(route('home', ['tanya' => 'kapan pendaftaran dibuka']))->assertOk()
            ->assertSee('Pendaftaran dibuka 01 Januari '.now()->addYear()->year.'. Jadwal terbaru');
        $this->get(route('home', ['tanya' => 'tahun ajaran']))->assertSee('Pendaftaran ini untuk Tahun Ajaran 2031/2032.');
        $this->get(route('home', ['tanya' => 'apa itu otp']))->assertSee('berlaku 7 menit');
    }

    public function test_homepage_handles_missing_answers_and_unsafe_input(): void
    {
        $this->get(route('home'))->assertOk()->assertSee('Cari jawaban')->assertDontSee('Belum ada jawaban');
        $this->get(route('home', ['tanya' => '<script>alert(1)</script>']))->assertOk()
            ->assertSee('Belum ada jawaban')
            ->assertDontSee('<script>alert(1)</script>', false);
        $this->get('/?tanya[]=otp')->assertOk()->assertDontSee('Belum ada jawaban');
        $this->get(route('home', ['tanya' => str_repeat('otp ', 5000)]))->assertOk();
    }
}
