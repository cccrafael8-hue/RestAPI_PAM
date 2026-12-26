<?php

use App\Http\Controllers\Api\V1\Admin\ProductController as AdminProductController;
use App\Models\Category;
use Illuminate\Support\Facades\Route;

// Tambahkan middleware auth + admin sesuai setup proyek nanti
Route::prefix('v1/admin')->group(function () {

    // Daftar kategori aktif
    Route::get('/categories', function () {
        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json([
            'success' => true,
            'data' => $categories,
        ]);
    });

    // CRUD Kelola Produk
    Route::get('/products', [AdminProductController::class, 'index']);
Route::post('/products', [AdminProductController::class, 'store']);
Route::get('/products/{product}', [AdminProductController::class, 'show']);
Route::put('/products/{product}', [AdminProductController::class, 'update']);
Route::patch('/products/{product}/deactivate', [AdminProductController::class, 'deactivate']);
Route::patch('/products/{product}/toggle-status', [AdminProductController::class, 'toggleStatus']);
Route::delete('/products/{product}', [AdminProductController::class, 'destroy']);

});