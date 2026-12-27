<?php

use App\Http\Controllers\Api\V1\Admin\OrderStatusController;
use App\Http\Controllers\Api\V1\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Catalog\ProductDetailController;
use App\Http\Controllers\Api\V1\Customer\ReviewController;
use App\Models\Category;
use Illuminate\Support\Facades\Route;

// F01 - Registrasi & Login: tukar ID token Firebase dengan token API
Route::post('/auth/firebase', [AuthController::class, 'firebase']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
});

// F06 - Detail Produk (publik)
Route::get('/v1/products/{product}', [ProductDetailController::class, 'show']);
Route::get('/v1/products/{product}/reviews', [ProductDetailController::class, 'reviews']);

// F14 - Ulasan & Rating Produk (pelanggan)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/v1/order-items/{orderItem}/review', [ReviewController::class, 'show']);
    Route::post('/v1/order-items/{orderItem}/review', [ReviewController::class, 'store']);
});

// F11 - Kelola Status Pesanan (admin)
Route::prefix('v1/admin')->middleware(['auth:sanctum', 'role:admin'])->group(function () {
    Route::get('/orders', [OrderStatusController::class, 'index']);
    Route::get('/orders/{order}', [OrderStatusController::class, 'show']);
    Route::put('/orders/{order}/status', [OrderStatusController::class, 'updateStatus']);
});

// TODO: tambahkan pengecekan role admin
Route::prefix('v1/admin')->middleware('auth:sanctum')->group(function () {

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
