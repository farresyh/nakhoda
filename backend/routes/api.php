<?php

use App\Http\Controllers\AgentController;
use App\Http\Controllers\Auth\AuthController;
use Illuminate\Support\Facades\Route;

// Public — frontend calls GET /sanctum/csrf-cookie before this (ADR-003).
Route::post('/login', [AuthController::class, 'login']);

Route::middleware(['auth:sanctum', 'account.active'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    // Leader/Admin Portal (AUTH-2) — USER-1..USER-5.
    Route::middleware('leader')->prefix('leader')->group(function () {
        Route::get('/agents', [AgentController::class, 'index']);
        Route::post('/agents', [AgentController::class, 'store']);
        Route::put('/agents/{agent}', [AgentController::class, 'update']);
        Route::post('/agents/{agent}/deactivate', [AgentController::class, 'deactivate']);
        Route::post('/agents/{agent}/reactivate', [AgentController::class, 'reactivate']);
    });
});
