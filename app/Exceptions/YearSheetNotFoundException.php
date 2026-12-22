<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Tab tahun yang diminta tidak ada di spreadsheet. Tab baru hanya dibuat lewat tombol Admin
 * (POST /api/sheets/create), tidak pernah otomatis saat membaca.
 */
class YearSheetNotFoundException extends RuntimeException
{
    public function __construct(public readonly string $year)
    {
        parent::__construct("Data tahun {$year} belum ada di spreadsheet.");
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'year_missing' => true,
            'message' => $this->getMessage() . ' Admin dapat menambahkannya lewat menu "Tambah tahun".',
        ], 404);
    }
}
