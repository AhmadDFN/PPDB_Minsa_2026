<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AdmissionPeriod;
use App\Models\SystemSetting;
use App\Support\FaqSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FaqAnswerController extends Controller
{
    public const UNKNOWN_ANSWER = 'Maaf, saya belum punya jawaban untuk pertanyaan itu. Silakan tanyakan ke PTSP lewat WhatsApp 0851-9591-5994, Senin sampai Jumat pukul 07.00 sampai 15.00 WIB.';

    /** Questions are answered and forgotten: sent by POST so they never reach a URL or access log. */
    public function __invoke(Request $request, FaqSearch $faqs): JsonResponse
    {
        $question = $request->validate(['question' => ['required', 'string', 'max:200']])['question'];
        $results = $faqs->search($question);

        return response()->json([
            'answer' => $results === [] ? self::UNKNOWN_ANSWER : strtr($results[0]['answer'], $this->liveValues()),
            'related' => array_column(array_slice($results, 1), 'question'),
        ]);
    }

    /** @return array<string, string> */
    private function liveValues(): array
    {
        $period = AdmissionPeriod::query()->active()->first();
        $notice = $period === null ? 'Pendaftaran belum dibuka' : $period->publicRegistrationNotice();

        return [
            'PPDBM' => SystemSetting::getShortName(),
            '{jadwal}' => $notice === null
                ? 'Pendaftaran sedang dibuka sampai '.$period->end_date->translatedFormat('d F Y').'.'
                : $notice.'.',
            '{periode}' => $period === null
                ? 'Tahun ajaran pendaftaran berikutnya belum diumumkan.'
                : 'Pendaftaran ini untuk Tahun Ajaran '.$period->academic_year.'.',
            '{otp_menit}' => (string) config('ppdb.otp.expiry_minutes'),
        ];
    }
}
