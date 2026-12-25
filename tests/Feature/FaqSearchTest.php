<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\FaqAnswerController;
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
    public function test_other_topics_are_not_answered(string $question): void
    {
        $this->assertSame([], (new FaqSearch)->search($question));
    }

    /** @return list<array{string}> */
    public static function questionsWithoutAnswers(): array
    {
        return [
            ['resep rendang'],
            ['Bagaimana cara mendaftar SMP negeri di Kota Madiun?'],
            ['???'],
            ['yang di mana'],
        ];
    }

    public function test_invitation_questions_only_get_the_public_explanation_without_dates(): void
    {
        AdmissionPeriod::factory()->active()->create(['start_date' => now()->addDays(20), 'end_date' => now()->addDays(40)])
            ->forceFill(['prestasi_start_date' => now()->addDays(2), 'prestasi_end_date' => now()->addDays(10)])->save();

        foreach (['Kapan jadwal jalur undangan dibuka?', 'syarat jalur prestasi', 'anak saya diundang'] as $question) {
            $answer = $this->postJson(route('faq.answer'), ['question' => $question])->assertOk()->json('answer');
            $this->assertStringStartsWith('Jalur Undangan hanya untuk anak yang menerima kode undangan', $answer);
            $this->assertDoesNotMatchRegularExpression('/\d/', $answer);
        }
    }

    public function test_faq_ids_are_unique(): void
    {
        $faqs = json_decode((string) file_get_contents(database_path('data/faq-ppdbm.json')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(count($faqs), count(array_unique(array_column($faqs, 'id'))));
    }

    public function test_answers_use_live_values(): void
    {
        AdmissionPeriod::factory()->active()->create([
            'academic_year' => '2031/2032',
            'start_date' => now()->addYear()->startOfYear(),
            'end_date' => now()->addYear()->endOfYear(),
        ]);
        config(['ppdb.otp.expiry_minutes' => 7]);
        $ask = fn (string $question): string => $this->postJson(route('faq.answer'), ['question' => $question])->assertOk()->json('answer');

        $this->assertStringContainsString('Pendaftaran dibuka 01 Januari '.now()->addYear()->year.'.', $ask('kapan pendaftaran dibuka'));
        $this->assertSame('Pendaftaran ini untuk Tahun Ajaran 2031/2032.', $ask('tahun ajaran'));
        $this->assertStringContainsString('berlaku 7 menit', $ask('apa itu otp'));
    }

    public function test_unknown_question_points_to_ptsp_and_bad_input_is_rejected(): void
    {
        $this->postJson(route('faq.answer'), ['question' => 'resep rendang'])->assertOk()
            ->assertExactJson(['answer' => FaqAnswerController::UNKNOWN_ANSWER, 'related' => []]);
        $this->assertStringContainsString('0851-9591-5994', FaqAnswerController::UNKNOWN_ANSWER);

        foreach (['', ['otp'], str_repeat('a', 201)] as $question) {
            $this->postJson(route('faq.answer'), ['question' => $question])->assertUnprocessable();
        }
    }

    public function test_homepage_keeps_the_faq_section_and_offers_the_bot(): void
    {
        $this->get(route('home'))->assertOk()->assertSee('Pertanyaan yang Sering Diajukan')
            ->assertSee('Tanya PPDBM')->assertDontSee('Cari jawaban');
    }
}
