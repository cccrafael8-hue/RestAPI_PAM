<?php

use App\Http\Controllers\Api\V1\Admin\ProductController;
use Illuminate\Support\Facades\Route;

// Aktifkan middleware saat F01 sudah selesai:
// ->middleware(['verify.firebase', 'role:admin'])
Route::prefix('v1/admin')->group(function () {
    Route::get('/products', [ProductController::class, 'index']);
    Route::post('/products', [ProductController::class, 'store']);
    Route::get('/products/{product}', [ProductController::class, 'show']);
    Route::put('/products/{product}', [ProductController::class, 'update']);
    Route::patch('/products/{product}/deactivate', [ProductController::class, 'deactivate']);
    Route::patch('/products/{product}/toggle-status', [ProductController::class, 'toggleStatus']);
    Route::delete('/products/{product}', [ProductController::class, 'destroy']);
});