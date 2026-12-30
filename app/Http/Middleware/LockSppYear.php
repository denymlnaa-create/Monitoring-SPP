<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class LockSppYear
{
    public function handle(Request $request, Closure $next): Response
    {
        // Kunci sebelum membaca, sampai penulisan Sheets, catatan dan tarif selesai.
        // Satu tab berbagi nomor baris. Menghapus berkas bisa menggeser baris lain.
        $year = (string) (($request->isMethod('GET') ? $request->query('year') : $request->input('year')) ?? '2026');
        try {
            return Cache::lock("spp-tab-{$year}", 180)->block(10, fn () => $next($request));
        } catch (LockTimeoutException) {
            return response()->json([
                'success' => false,
                'message' => "Data tahun {$year} sedang diproses. Coba lagi sebentar.",
            ], 409);
        }
    }
}
