<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Parameter "year" (query atau body) wajib 4 digit angka, mis. 2026.
 * Nama tahun dipakai langsung sebagai nama tab spreadsheet, jadi nilai lain ditolak.
 */
class ValidateYearParam
{
    public function handle(Request $request, Closure $next): Response
    {
        foreach ([$request->query('year'), $request->input('year')] as $year) {
            if ($year !== null && $year !== '' && !(is_scalar($year) && preg_match('/^\d{4}$/', trim((string) $year)))) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tahun tidak valid. Gunakan 4 digit angka, mis. 2026.',
                    'errors' => ['year' => ['Tahun tidak valid. Gunakan 4 digit angka, mis. 2026.']],
                ], 422);
            }
        }

        return $next($request);
    }
}
