<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pencatat riwayat aktivitas ke tabel activity_logs.
 * Gagal mencatat log TIDAK boleh menggagalkan aksi utama, jadi semua error hanya ditulis ke laravel.log.
 */
class ActivityLogger
{
    /**
     * @param array{
     *     source?: string, tahun?: string|null, subject_type?: string|null, subject_key?: string|null,
     *     old?: array|null, new?: array|null, user?: User|null, user_name?: string|null
     * } $options
     */
    public function log(string $action, string $description, array $options = []): bool
    {
        try {
            $source = $options['source'] ?? 'web';

            // Perubahan dari spreadsheet / sistem tidak punya pelaku yang login di web
            $user = array_key_exists('user', $options)
                ? $options['user']
                : ($source === 'web' ? Auth::user() : null);

            $request = app()->runningInConsole() ? null : request();

            ActivityLog::create([
                'user_id' => $user?->id,
                'user_name' => $options['user_name'] ?? $user?->name,
                'action' => $action,
                'source' => $source,
                'tahun' => $options['tahun'] ?? null,
                'subject_type' => $options['subject_type'] ?? null,
                'subject_key' => isset($options['subject_key']) ? mb_substr((string) $options['subject_key'], 0, 191) : null,
                'description' => $description,
                'old_values' => $options['old'] ?? null,
                'new_values' => $options['new'] ?? null,
                'ip_address' => $request?->ip(),
                'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
            ]);

            return true;
        } catch (Throwable $e) {
            Log::error('Gagal mencatat activity log: '.$e->getMessage(), ['action' => $action]);

            return false;
        }
    }
}
