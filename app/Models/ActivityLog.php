<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    /**
     * Label aksi dalam Bahasa Indonesia untuk ditampilkan di halaman Riwayat Aktivitas.
     */
    public const ACTION_LABELS = [
        'spp_create' => 'Tambah berkas',
        'spp_update' => 'Ubah berkas',
        'spp_milestone' => 'Update tahap',
        'spp_delete' => 'Hapus berkas',
        'spp_catatan' => 'Ubah catatan',
        'pdf_upload' => 'Unggah PDF',
        'pdf_replace' => 'Ganti PDF',
        'pdf_archive' => 'Arsipkan PDF',
        'pdf_delete' => 'Hapus PDF permanen',
        'sheet_create' => 'Tambah berkas (spreadsheet)',
        'sheet_update' => 'Ubah berkas (spreadsheet)',
        'sheet_delete' => 'Hapus berkas (spreadsheet)',
        'sync_initial' => 'Sinkron awal',
        'year_create' => 'Tambah tahun',
        'master_create' => 'Tambah pilihan PT/alat',
        'user_create' => 'Tambah akun',
        'user_update' => 'Ubah akun',
        'user_delete' => 'Hapus akun',
        'login' => 'Login',
        'login_failed' => 'Login gagal',
        'login_locked' => 'Login dikunci',
        'password_change' => 'Ganti password',
        'logout' => 'Logout',
    ];

    protected $fillable = [
        'user_id',
        'user_name',
        'action',
        'source',
        'tahun',
        'subject_type',
        'subject_key',
        'description',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actionLabel(): string
    {
        return self::ACTION_LABELS[$this->action] ?? $this->action;
    }
}
