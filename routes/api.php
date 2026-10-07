<?php

use App\Http\Controllers\Api\V1\AuthApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Public routes
    Route::post('auth/login', [AuthApiController::class, 'login'])
        ->middleware('throttle:login');

    // Protected routes
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('auth/me', [AuthApiController::class, 'me']);
        Route::post('auth/logout', [AuthApiController::class, 'logout']);
    });
});
