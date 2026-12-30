<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PilihanSpp extends Model
{
    protected $table = 'pilihan_spp';

    protected $fillable = ['kategori', 'nama'];

    public static function jenisSpp(string $nama): string
    {
        return preg_match('/^SPP\s*-?\s*LS$/iu', trim($nama)) ? 'SPP-LS' : $nama;
    }
}
