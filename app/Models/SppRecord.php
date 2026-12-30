<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Salinan (mirror) satu baris berkas SPP dari Google Sheets.
 */
class SppRecord extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope('tab_aktif', fn ($query) => $query->where('spp_records.versi_lama', 0));
    }

    protected $fillable = [
        'tahun',
        'no_spp',
        'no_spp_key',
        'supplier_id',
        'nama_supplier',
        'nomor_kontrak',
        'jenis_alat',
        'nilai_kontrak',
        'nilai_tagihan',
        'nilai_sp2d',
        'status',
        'tahap',
        'row_index',
        'data',
        'pengaturan_pajak',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'pengaturan_pajak' => 'array',
            'nilai_kontrak' => 'decimal:2',
            'nilai_tagihan' => 'decimal:2',
            'nilai_sp2d' => 'decimal:2',
            'synced_at' => 'datetime',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public static function keyOf(string $noSpp): string
    {
        return mb_substr(mb_strtolower(trim($noSpp), 'UTF-8'), 0, 191);
    }
}
