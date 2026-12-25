<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Authentication\RegenerateInitialPasswordAction;
use App\Http\Controllers\Controller;
use App\Models\Applicant;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;

class InitialPasswordRegenerationController extends Controller
{
    public function store(Request $request, Applicant $applicant, RegenerateInitialPasswordAction $action): RedirectResponse
    {
        abort_unless($request->user()?->canRegenerateInitialPassword(), 403);
        $request->session()->forget('ptsp_initial_password_handoff');
        $data = $request->validate([
            'identity_verified' => ['required', 'accepted'],
            'credential_version' => ['required', 'string', 'size:64'],
        ], [
            'identity_verified.required' => 'Konfirmasi pemeriksaan identitas terlebih dahulu.',
            'identity_verified.accepted' => 'Konfirmasi pemeriksaan identitas terlebih dahulu.',
        ]);

        try {
            $password = $action->execute($applicant, $request->user(), $request->boolean('identity_verified'), $data['credential_version']);
        } catch (AuthorizationException $e) {
            throw $e;
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['initial_password' => $e->getMessage()]);
        } catch (\Throwable) {
            abort(500, 'Bantuan kata sandi belum dapat diselesaikan. Silakan hubungi pengelola sistem.');
        }

        $request->session()->put('ptsp_initial_password_handoff', [
            'actor_id' => $request->user()->id,
            'user_id' => $applicant->user_id,
            'expires_at' => now()->addMinutes(10)->timestamp,
            'encrypted' => Crypt::encryptString($password),
        ]);

        return redirect()->route('admin.applicants.initial-password.show');
    }

    public function show(Request $request): Response|RedirectResponse
    {
        abort_unless($request->user()?->canRegenerateInitialPassword(), 403);
        $handoff = $request->session()->pull('ptsp_initial_password_handoff');
        if (! is_array($handoff) || ($handoff['actor_id'] ?? null) !== $request->user()->id
            || ($handoff['expires_at'] ?? 0) <= now()->timestamp) {
            return redirect()->route('admin.applicants.index')->with('info', 'Tampilan kata sandi baru sudah tidak tersedia.');
        }

        $user = User::find($handoff['user_id'] ?? null);
        try {
            $password = Crypt::decryptString($handoff['encrypted'] ?? '');
        } catch (DecryptException) {
            return redirect()->route('admin.applicants.index');
        }

        if (! $user || ! RegenerateInitialPasswordAction::eligible($user) || ! Hash::check($password, $user->password)) {
            return redirect()->route('admin.applicants.index')->with('info', 'Kata sandi telah berubah atau akun tidak memenuhi syarat.');
        }

        return response()->view('admin.applicants.initial-password', ['password' => $password])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
