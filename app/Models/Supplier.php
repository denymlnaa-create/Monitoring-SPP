<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    protected $fillable = ['nama', 'nama_normalized', 'tampil_di_pilihan'];

    protected $casts = ['tampil_di_pilihan' => 'boolean'];

    public function sppRecords(): HasMany
    {
        return $this->hasMany(SppRecord::class);
    }

    /**
     * Rapikan nama PT: spasi ganda dijadikan satu, huruf kecil semua.
     */
    public static function normalizeName(string $nama): string
    {
        $clean = preg_replace('/\s+/u', ' ', trim($nama)) ?? trim($nama);

        return mb_substr(mb_strtolower($clean, 'UTF-8'), 0, 191);
    }
}
