<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TarifPajak extends Model
{
    protected $table = 'tarif_pajak';

    protected $fillable = ['jenis', 'persen'];

    public $timestamps = false;

    public static function pilihan(): array
    {
        $hasil = ['ppn' => [], 'pph' => []];
        foreach (self::orderBy('persen')->get() as $tarif) {
            $hasil[$tarif->jenis][] = (string) (float) $tarif->persen;
        }

        return $hasil;
    }
}
