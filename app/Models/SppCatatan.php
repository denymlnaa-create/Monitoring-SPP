<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Catatan bebas untuk satu berkas SPP (alasan ditolak, kenapa tertunda, dll).
 */
class SppCatatan extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope('tab_aktif', fn ($query) => $query->where('spp_catatan.versi_lama', 0));
    }

    protected $table = 'spp_catatan';

    protected $fillable = ['tahun', 'no_spp', 'no_spp_key', 'catatan', 'user_id', 'user_name'];

    public static function findFor(string $tahun, string $noSpp): ?self
    {
        return self::where('tahun', $tahun)->where('no_spp_key', SppRecord::keyOf($noSpp))->first();
    }
}
