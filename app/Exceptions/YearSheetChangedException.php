<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;

class YearSheetChangedException extends YearSheetNotFoundException
{
    public function render(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'tab_changed' => true,
            'message' => "Tab {$this->year} sudah berganti. Muat ulang halaman dan cek tahun sebelum menyimpan.",
        ], 409);
    }
}
