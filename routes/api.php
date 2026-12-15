<?php

use App\Http\Controllers\Api\V1\AkunApiController;
use App\Http\Controllers\Api\V1\AuditLogApiController;
use App\Http\Controllers\Api\V1\AuthApiController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DombaController;
use App\Http\Controllers\Api\V1\DombaImportApiController;
use App\Http\Controllers\Api\V1\KekerabatanApiController;
use App\Http\Controllers\Api\V1\PedigreeApiController;
use App\Http\Controllers\Api\V1\PerformaApiController;
use App\Http\Controllers\Api\V1\PerkawinanApiController;
use App\Http\Controllers\Api\V1\UserApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Public routes
    Route::post('auth/login', [AuthApiController::class, 'login'])
        ->middleware('throttle:login');

    // Protected routes
    Route::middleware(['auth:sanctum', 'aktif'])->group(function () {
        Route::get('auth/me', [AuthApiController::class, 'me']);
        Route::post('auth/logout', [AuthApiController::class, 'logout']);
        // Modul 8: ganti password sendiri (semua role). throttle inline: 5 percobaan/menit.
        Route::post('auth/change-password', [AkunApiController::class, 'gantiPassword'])
            ->middleware('throttle:5,1');

        // Modul 1: Manajemen Data Domba
        Route::middleware('role:admin,peternak')->group(function () {
            Route::get('domba', [DombaController::class, 'index']);
            Route::get('domba/{id}', [DombaController::class, 'show']);
            Route::post('domba', [DombaController::class, 'store']);
        });

        // Modul 3: Pencatatan Performa
        Route::middleware('role:admin,peternak')->group(function () {
            Route::get('performa', [PerformaApiController::class, 'index']);
            Route::post('performa', [PerformaApiController::class, 'store']);
        });

        // Modul 4: Riwayat Perkawinan
        Route::middleware('role:admin,peternak')->group(function () {
            Route::get('perkawinan', [PerkawinanApiController::class, 'index']);
            Route::post('perkawinan', [PerkawinanApiController::class, 'store']);
            Route::post('perkawinan/{perkawinan}/laporkan-kelahiran', [PerkawinanApiController::class, 'laporkanKelahiran'])
                ->whereNumber('perkawinan');
        });

        // Modul 5: Pedigree
        Route::middleware('role:admin,peternak')->group(function () {
            Route::get('domba/{domba}/pedigree', [PedigreeApiController::class, 'show'])->whereNumber('domba');
        });

        // Modul 7: Kekerabatan & Rekomendasi
        Route::middleware('role:admin,peternak')->group(function () {
            Route::get('kekerabatan/check', [KekerabatanApiController::class, 'check']);
            Route::get('kekerabatan/recommend/{domba}', [KekerabatanApiController::class, 'recommend']);
        });

        Route::middleware('role:admin')->group(function () {
            Route::put('domba/{id}', [DombaController::class, 'update']);
            Route::post('domba/{id}/verify', [DombaController::class, 'verify']);
            Route::post('domba/bulk-verify', [DombaController::class, 'bulkVerify']);
            Route::post('domba/{id}/deactivate', [DombaController::class, 'deactivate']);

            // Import data domba (XLSX/CSV)
            Route::get('domba/import/template', [DombaImportApiController::class, 'template']);
            Route::post('domba/import', [DombaImportApiController::class, 'store']);
            Route::get('domba/import/{job}/status', [DombaImportApiController::class, 'status'])->whereUuid('job');
            Route::get('domba/import/{job}/errors', [DombaImportApiController::class, 'errors'])->whereUuid('job');

            // Modul 8: Manajemen Pengguna
            Route::get('users', [UserApiController::class, 'index']);
            Route::post('users', [UserApiController::class, 'store']);
            Route::put('users/{user}', [UserApiController::class, 'update'])->whereNumber('user');
            Route::post('users/{user}/reset-password', [UserApiController::class, 'resetPassword'])->whereNumber('user');

            // Modul 16: Audit Log
            Route::get('audit-log', [AuditLogApiController::class, 'index']);
        });

        // Modul 6: Dashboard
        Route::middleware('role:admin,peternak')->group(function () {
            Route::get('dashboard/summary', [DashboardController::class, 'summary']);
        });
    });
});
