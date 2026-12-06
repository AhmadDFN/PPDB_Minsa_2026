<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Authentication\IssuePtspActivationTokenAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\IssuePtspActivationTokenRequest;
use App\Models\Applicant;
use App\Models\PtspActivationToken;
use App\Support\PtspQrCodeGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class PtspActivationController extends Controller
{
    public function store(IssuePtspActivationTokenRequest $request, Applicant $applicant, IssuePtspActivationTokenAction $action): JsonResponse
    {
        try {
            $credentials = $action->execute($applicant, $request->user(), $request->boolean('identity_verified'));
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['applicant' => $exception->getMessage()]);
        }

        $record = PtspActivationToken::query()
            ->where('token_hash', hash('sha256', $credentials['token']))
            ->firstOrFail();

        // AUTH-14: token lives in the URL fragment, not the path or query.
        $activationUrl = route('ptsp.activation.form').'#'.$credentials['token'];
        $qrSvg = app(PtspQrCodeGenerator::class)->generate($activationUrl);

        return response()->json([
            'activation_url' => $activationUrl,
            'manual_code' => $credentials['manual_code'],
            'qr_svg' => $qrSvg,
            'expires_at' => $record->expires_at->toIso8601String(),
        ])->header('Cache-Control', 'no-store, max-age=0');
    }
}
