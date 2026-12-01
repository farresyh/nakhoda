<?php

use Illuminate\Support\Facades\Route;

// API-only backend (ADR-001): do not render Blade UI on `/`.
Route::get('/', fn () => response()->json([
    'app' => config('app.name'),
    'status' => 'ok',
]));
