<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use App\Support\PasswordRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Pengguna yang sedang login mengganti password-nya sendiri (semua peran).
 */
class ProfileController extends Controller
{
    /** Salah password lama per akun sebelum dikunci sementara (cegah tebak password lewat form ini). */
    public const MAX_WRONG_CURRENT = 5;

    public function __construct(protected ActivityLogger $logger) {}

    /**
     * PUT /api/profile/password
     */
    public function updatePassword(Request $request): JsonResponse
    {
        $user = $request->user();
        $key = 'password-change:'.$user->id;

        if (RateLimiter::tooManyAttempts($key, self::MAX_WRONG_CURRENT)) {
            $seconds = RateLimiter::availableIn($key);

            return response()->json([
                'success' => false,
                'message' => "Terlalu banyak percobaan dengan password lama yang salah. Coba lagi dalam {$seconds} detik.",
            ], 429);
        }

        $validated = $request->validate([
            'current_password' => 'required|string',
            'password' => [...PasswordRules::rules(), 'confirmed', 'different:current_password'],
        ], [
            'current_password.required' => 'Password lama wajib diisi.',
            ...PasswordRules::messages('password', 'Password baru'),
            'password.confirmed' => 'Ulangi password baru belum sama.',
            'password.different' => 'Password baru harus berbeda dari password lama.',
        ]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            RateLimiter::hit($key, 300);
            $msg = 'Password lama tidak sesuai.';

            return response()->json(['success' => false, 'message' => $msg, 'errors' => ['current_password' => [$msg]]], 422);
        }

        RateLimiter::clear($key);
        $user->update(['password' => $validated['password']]); // di-hash otomatis (cast 'hashed')

        $this->logger->log('password_change', "Mengganti password akun '{$user->username}' sendiri.", [
            'subject_type' => 'user',
            'subject_key' => $user->username,
            'new' => ['password' => 'diganti'],
        ]);

        return response()->json(['success' => true, 'message' => 'Password berhasil diganti. Gunakan password baru saat login berikutnya.']);
    }
}
