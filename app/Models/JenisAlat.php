<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Daftar jenis alat / barang bantuan (pilihan dropdown "Jenis alat / barang").
 */
class JenisAlat extends Model
{
    protected $table = 'jenis_alat';

    protected $fillable = ['nama', 'nama_normalized'];

    /**
     * Sama seperti Supplier::normalizeName(): spasi ganda jadi satu, huruf kecil semua.
     */
    public static function normalizeName(string $nama): string
    {
        return Supplier::normalizeName($nama);
    }
}
