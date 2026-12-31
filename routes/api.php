<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\DokumenKontrakController;
use App\Http\Controllers\MasterDataController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SPPController;
use App\Http\Controllers\SheetsController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\LockSppYear;

/*
|--------------------------------------------------------------------------
| API Routes - Dashboard Monitoring Kontrak SPP & SP2D (Ditjen PSP)
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {
    // Akses Baca (Admin, Editor & Read Only)
    Route::get('/status', [SheetsController::class, 'getStatus']);
    // Pembacaan daftar juga menyinkronkan data lokal, termasuk perpindahan catatan.
    Route::middleware(LockSppYear::class)->group(function () {
        Route::get('/spp', [SPPController::class, 'listSPP']);
        Route::get('/spp/{no_spp}', [SPPController::class, 'getSPP']);
    });
    Route::get('/master-data', [MasterDataController::class, 'index']);

    // Ganti password akun sendiri (semua peran)
    Route::put('/profile/password', [ProfileController::class, 'updatePassword']);

    // Akses Tulis Data SPP (Admin & Editor)
    Route::middleware('editor')->group(function () {
        Route::prefix('dokumen')->controller(DokumenKontrakController::class)->group(function () {
            Route::post('daftar', 'daftar');
            Route::post('unggahan', 'mulai');
            Route::post('unggahan/{id}', 'bagian')->whereUuid('id');
            Route::delete('unggahan/{id}', 'batal')->whereUuid('id');
            Route::post('pasang', 'pasang')->middleware(LockSppYear::class);
            Route::get('{id}', 'buka')->whereUuid('id');
            Route::delete('{id}', 'hapus')->whereUuid('id')->middleware('admin');
        });
        Route::middleware(LockSppYear::class)->group(function () {
            Route::post('/spp', [SPPController::class, 'createSPP']);
            Route::put('/spp/{no_spp}', [SPPController::class, 'updateSPP']);
            Route::post('/spp/milestone', [SPPController::class, 'updateMilestone']);
            Route::delete('/spp/{no_spp}', [SPPController::class, 'deleteSPP']);
        });
        Route::post('/master-data/{type}', [MasterDataController::class, 'store'])
            ->whereIn('type', ['supplier', 'alat', 'jenis_spp', 'sumber', 'ppn', 'pph']);
    });

    // Akses Penuh Admin (Kelola Akun Pengguna & Tambah Sheet Tahun)
    Route::middleware('admin')->group(function () {
        Route::post('/sheets/create', [SheetsController::class, 'createSheet']);
        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::put('/users/{id}', [UserController::class, 'update']);
        Route::delete('/users/{id}', [UserController::class, 'destroy']);
        Route::get('/activity-logs', [ActivityLogController::class, 'index']);
    });
});
