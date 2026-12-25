<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureApplicant;
use App\Http\Middleware\EnsurePasswordNotTemporary;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn (Request $request): string => $request->is('admin', 'admin/*', 'wawancara', 'wawancara/*')
            ? route('admin.login')
            : route('login'));
        // Daftar proxy ada di config/trustedproxy.php. Host tidak diteruskan karena pengunjung bisa mengisinya sendiri.
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
        $middleware->alias([
            'active' => EnsureAccountIsActive::class,
            'applicant' => EnsureApplicant::class,
            'ensure.password.not.temporary' => EnsurePasswordNotTemporary::class,
            'admin' => EnsureAdmin::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['invitation_code', 'device_token', 'api_key', 'number_key']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // Examiners get the reason and a way back; the status code stays the same.
        $exceptions->render(function (HttpException $exception, Request $request): ?Response {
            $status = $exception->getStatusCode();
            if (! in_array($status, [403, 409], true) || $request->expectsJson()
                || ! $request->routeIs('interview.*') || ! $request->user()?->hasRole('interviewer')) {
                return null;
            }
            // Only abort() messages are written for users; subclasses carry framework text.
            $message = $exception::class === HttpException::class ? $exception->getMessage() : '';

            return response()->view('interview.blocked', [
                'message' => $message !== '' ? $message : ($status === 403
                    ? 'Nomor pendaftaran tidak ditemukan, jadwalnya belum terbit, atau tidak termasuk penugasan Anda. Periksa nomor dan penugasan yang dipilih, lalu hubungi Admin bila sudah benar.'
                    : 'Data berubah atau sedang dipakai. Kembali, lalu coba lagi.'),
            ], $status)->header('Cache-Control', 'private, no-store');
        });
    })->create();
