<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use App\Services\MathCaptchaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function __construct(
        protected MathCaptchaService $captcha,
        protected ActivityLogger $activityLogger,
    ) {
    }

    /**
     * Tampilkan halaman login dan buat soal CAPTCHA baru di session server.
     */
    public function showLogin(Request $request): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect('/');
        }

        $this->captcha->generateQuestion($request);

        return view('auth.login');
    }

    /**
     * Kembalikan gambar PNG murni CAPTCHA penjumlahan dari session server.
     */
    public function captchaImage(Request $request): Response
    {
        $forceRefresh = $request->boolean('refresh', false);
        $expression = $this->captcha->getOrRefreshExpression($request, $forceRefresh);
        $pngBinary = $this->captcha->renderPng($expression);

        return response($pngBinary, 200, [
            'Content-Type'  => 'image/png',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma'        => 'no-cache',
            'Expires'       => '0',
        ]);
    }

    /**
     * Proses autentikasi akun menggunakan username, password, dan CAPTCHA penjumlahan.
     */
    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'username'       => 'required|string',
            'password'       => 'required|string',
            'captcha_answer' => 'required|integer',
        ], [
            'username.required'       => 'Username wajib diisi.',
            'password.required'       => 'Password wajib diisi.',
            'captcha_answer.required' => 'Hasil perhitungan CAPTCHA wajib diisi.',
            'captcha_answer.integer'  => 'Jawaban CAPTCHA harus berupa angka.',
        ]);

        $loginInput = trim($credentials['username']);
        $password = $credentials['password'];

        // Batasi tebakan password: per username+IP, dan per IP (menebak banyak username sekaligus)
        $throttleKeys = [
            'login:'.mb_strtolower($loginInput).'|'.$request->ip() => self::MAX_ATTEMPTS_PER_USER,
            'login-ip:'.$request->ip() => self::MAX_ATTEMPTS_PER_IP,
        ];
        foreach ($throttleKeys as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return $this->lockedResponse($request, $key);
            }
        }

        if (!$this->captcha->verify($request, (int) $credentials['captcha_answer'])) {
            $this->hitThrottle($throttleKeys);
            $this->captcha->generateQuestion($request);

            return back()
                ->withErrors(['captcha_answer' => 'Jawaban CAPTCHA tidak sesuai. Silakan coba lagi.'])
                ->onlyInput('username');
        }

        // Coba cocokkan username terlebih dahulu, atau email bila user menginput email
        $authenticated = Auth::attempt(['username' => $loginInput, 'password' => $password]);
        if (!$authenticated && filter_var($loginInput, FILTER_VALIDATE_EMAIL)) {
            $authenticated = Auth::attempt(['email' => $loginInput, 'password' => $password]);
        }

        if (!$authenticated) {
            $this->hitThrottle($throttleKeys);
            $this->activityLogger->log('login_failed', "Percobaan login gagal dengan username '{$loginInput}'.", [
                'subject_type' => 'auth',
                'subject_key'  => $loginInput,
                'user'         => null,
                'user_name'    => mb_substr($loginInput, 0, 100),
            ]);
            $this->captcha->generateQuestion($request);

            return back()
                ->withErrors(['username' => 'Username atau password tidak sesuai.'])
                ->onlyInput('username');
        }

        RateLimiter::clear(array_key_first($throttleKeys));
        $this->captcha->clear($request);
        $request->session()->regenerate();

        $this->activityLogger->log('login', 'Login ke dashboard.', [
            'subject_type' => 'auth',
            'subject_key'  => Auth::user()?->username,
        ]);

        return redirect()->intended('/');
    }

    /** Gagal login (password / CAPTCHA salah) per username+IP sebelum dikunci sementara. */
    public const MAX_ATTEMPTS_PER_USER = 5;

    /** Gagal login per IP (semua username) sebelum dikunci sementara. */
    public const MAX_ATTEMPTS_PER_IP = 20;

    /** Lama kunci sementara, detik. */
    public const LOCK_SECONDS = 60;

    protected function hitThrottle(array $throttleKeys): void
    {
        foreach (array_keys($throttleKeys) as $key) {
            RateLimiter::hit($key, self::LOCK_SECONDS);
        }
    }

    protected function lockedResponse(Request $request, string $key): RedirectResponse
    {
        $seconds = max(1, RateLimiter::availableIn($key));
        $this->captcha->generateQuestion($request);

        // Dicatat sekali per masa kunci, supaya riwayat tidak banjir saat ada serangan
        if (Cache::add("login-locked-logged:{$key}", true, $seconds)) {
            $username = mb_substr(trim((string) $request->input('username')), 0, 100);
            $this->activityLogger->log('login_locked', "Login dikunci sementara {$seconds} detik karena terlalu banyak percobaan gagal (username '{$username}').", [
                'subject_type' => 'auth',
                'subject_key'  => $username,
                'user'         => null,
                'user_name'    => $username,
            ]);
        }

        return back()
            ->withErrors(['username' => "Terlalu banyak percobaan login yang gagal. Coba lagi dalam {$seconds} detik."])
            ->onlyInput('username');
    }

    /**
     * Keluar dari sesi aktif.
     */
    public function logout(Request $request): RedirectResponse
    {
        $this->activityLogger->log('logout', 'Logout dari dashboard.', [
            'subject_type' => 'auth',
            'subject_key'  => Auth::user()?->username,
        ]);

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
