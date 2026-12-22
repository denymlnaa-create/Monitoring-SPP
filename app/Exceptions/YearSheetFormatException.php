<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;

/**
 * Tab tahun ada, tetapi baris judulnya tidak sesuai layout 36 kolom (A:AJ), mis. tab lama 2023–2025
 * di spreadsheet asli. Tab seperti ini tidak dibaca dan tidak ditulis: kalau dipaksa, kolomnya salah
 * baca (nilai uang masuk ke "jenis alat") dan simpanan dari web bisa merusak data asli.
 *
 * Turunan YearSheetNotFoundException supaya semua catch yang sudah ada di controller ikut menanganinya.
 */
class YearSheetFormatException extends YearSheetNotFoundException
{
    public function render(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'year_nonstandard' => true,
            'message' => "Tab {$this->year} di spreadsheet belum sesuai format 36 kolom (seperti tab 2026), "
                . 'jadi belum bisa dibuka di dashboard supaya datanya tidak salah baca atau rusak. '
                . 'Tab ini perlu distandarisasi dulu.',
        ], 409);
    }
}
