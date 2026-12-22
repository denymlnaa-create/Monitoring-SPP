<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AuthController;
use App\Services\GoogleSheetsService;

// Endpoint ringan untuk menyegarkan token CSRF jika halaman login dibuka lama
Route::get('/csrf-token', function (\Illuminate\Http\Request $request) {
    $request->session()->regenerateToken();
    return response()->json(['token' => csrf_token()]);
})->name('csrf.refresh');

// Autentikasi Pengguna
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.post');
    Route::get('/captcha/image', [AuthController::class, 'captchaImage'])->name('captcha.image');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

// Halaman Utama Dashboard & Rekap Nilai SP2D (Wajib Login)
Route::middleware('auth')->group(function () {
    Route::get('/', function () {
        return view('dashboard');
    })->name('dashboard');

    Route::get('/rekap-sp2d', function () {
        return view('rekap-sp2d');
    })->name('rekap-sp2d');

    // Panduan penggunaan untuk semua peran (bisa dicetak / disimpan sebagai PDF)
    Route::view('/panduan', 'panduan')->name('panduan');

    Route::get('/riwayat-aktivitas', [ActivityLogController::class, 'page'])
        ->middleware('admin')
        ->name('riwayat-aktivitas');

    Route::middleware('admin')->get('/test-connection', function () {
        try {
            $service = app(GoogleSheetsService::class);
            $years   = $service->listSheetYears();
            $rows    = $service->getAllRows('2026');

            return response()->json([
                'status'          => 'OK ✅',
                'spreadsheet_id'  => $service->getSpreadsheetId(),
                'sheet_tabs'      => array_column($years, 'title'),
                'total_rows_2026' => count($rows),
                'sample_row'      => $rows[0] ?? null,
            ], 200, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => 'ERROR ❌',
                'message' => $e->getMessage(),
            ], 500, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }
    });
});
