<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DrugSearchController;
use App\Http\Controllers\UserMedicationController;
use Illuminate\Support\Facades\Route;

// Public routes
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// Public drug search (with rate limiting)
Route::get('/drugs/search', [DrugSearchController::class, 'search']);

// Protected routes (require authentication)
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    
    // User medication routes
    Route::post('/medications', [UserMedicationController::class, 'add']);
    Route::delete('/medications/{rxcui}', [UserMedicationController::class, 'delete']);
    Route::get('/medications', [UserMedicationController::class, 'index']);
});

