<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Pilihan bersama untuk form SPP. Tidak mengubah aturan dropdown di Google Sheets. */
class JenisKontrak extends Model
{
    protected $table = 'jenis_kontrak';

    protected $fillable = ['nama', 'nama_normalized'];
}
