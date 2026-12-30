<?php

namespace App\Http\Controllers;

use App\Exceptions\SheetsUserException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

abstract class Controller
{
    /**
     * Balasan error untuk aksi yang menyentuh Google Sheets. Pesan yang ditulis untuk pengguna
     * (SheetsUserException) ditampilkan; error lain (balasan mentah Google, path file, dll.) hanya
     * dicatat di log dengan kode singkat yang bisa dicari Admin di storage/logs/laravel.log.
     */
    protected function sheetsErrorResponse(string $action, Throwable $e, array $extra = []): JsonResponse
    {
        if ($e instanceof SheetsUserException && $e->getCode() === 409) {
            return $this->barisBerubahResponse();
        }
        if ($e instanceof SheetsUserException) {
            $message = "{$action}: {$e->getMessage()}";
        } else {
            $kode = Str::upper(Str::random(6));
            Log::error("[{$kode}] {$action}: {$e->getMessage()}", ['exception' => $e]);
            $message = "{$action}: terjadi gangguan saat menghubungi Google Sheets. Coba lagi beberapa saat; "
                ."bila berulang, laporkan ke Admin (kode: {$kode}).";
        }

        return response()->json(['success' => false, ...$extra, 'message' => $message], 500);
    }

    protected function barisBerubahResponse(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'baris_berubah' => true,
            'message' => 'Berkas sudah berubah atau versinya belum tersedia. Muat ulang dan periksa data terbaru.',
        ], 409);
    }
}
