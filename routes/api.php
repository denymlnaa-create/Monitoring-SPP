<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\MasterDataController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SPPController;
use App\Http\Controllers\SheetsController;
use App\Http\Controllers\UserController;

/*
|--------------------------------------------------------------------------
| API Routes - Dashboard Monitoring Kontrak SPP & SP2D (Ditjen PSP)
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {
    // Akses Baca (Admin, Editor & Read Only)
    Route::get('/status', [SheetsController::class, 'getStatus']);
    Route::get('/spp', [SPPController::class, 'listSPP']);
    Route::get('/spp/{no_spp}', [SPPController::class, 'getSPP']);
    Route::get('/master-data', [MasterDataController::class, 'index']);

    // Ganti password akun sendiri (semua peran)
    Route::put('/profile/password', [ProfileController::class, 'updatePassword']);

    // Akses Tulis Data SPP (Admin & Editor)
    Route::middleware('editor')->group(function () {
        Route::post('/spp', [SPPController::class, 'createSPP']);
        Route::put('/spp/{no_spp}', [SPPController::class, 'updateSPP']);
        Route::post('/spp/milestone', [SPPController::class, 'updateMilestone']);
        Route::delete('/spp/{no_spp}', [SPPController::class, 'deleteSPP']);
        Route::post('/master-data/{type}', [MasterDataController::class, 'store'])->whereIn('type', ['supplier', 'alat', 'kontrak', 'ppn', 'pph']);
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
