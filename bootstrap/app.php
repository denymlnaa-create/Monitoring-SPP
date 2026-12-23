<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Aktifkan pembacaan cookie & sesi login web pada route API dashboard.
        // Karena API memakai sesi login (cookie), permintaan POST/PUT/DELETE wajib membawa token CSRF
        // (header X-CSRF-TOKEN dari <meta name="csrf-token">, dikirim apiFetchJson di common.js).
        $middleware->api(prepend: [
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
        ]);
        // Header keamanan untuk semua respons (halaman & API)
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        // Parameter tahun = nama tab spreadsheet, wajib 4 digit
        $middleware->api(append: [
            \App\Http\Middleware\ValidateYearParam::class,
        ]);

        $middleware->alias([
            'admin'  => \App\Http\Middleware\EnsureAdminRole::class,
            'editor' => \App\Http\Middleware\EnsureEditorRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(function (Request $request, Throwable $e) {
            return $request->is('api/*') || $request->expectsJson();
        });

        // Tangani 419 Page Expired (TokenMismatch) secara ramah tanpa layar error 419
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if ($e->getStatusCode() !== 419) {
                return null;
            }

            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Sesi halaman telah habis. Silakan muat ulang halaman dan coba lagi.',
                ], 419);
            }

            if ($request->is('logout')) {
                return redirect()->route('login');
            }

            if ($request->is('login')) {
                return redirect()
                    ->route('login')
                    ->withInput($request->only('username'))
                    ->withErrors(['username' => 'Sesi halaman login sempat kedaluwarsa karena terlalu lama dibuka. Silakan klik Masuk kembali.']);
            }

            return redirect()
                ->back()
                ->withInput($request->except('password'))
                ->withErrors(['session' => 'Sesi halaman telah kedaluwarsa. Silakan ulangi aksi Anda.']);
        });
    })->create();
