<?php

use App\Http\Controllers\Api\V1\Admin\CategoryController;
use App\Http\Controllers\Api\V1\Customer\OrderController;
use App\Http\Controllers\Api\V1\Public\ProductController;
use App\Http\Controllers\Api\V1\Shared\NotificationController;
use Illuminate\Support\Facades\Route;

// Catatan: belum pakai login (F01). Nanti bungkus dengan middleware auth.
Route::prefix('v1')->group(function () {
    // F03 Kategori
    Route::get('categories', [CategoryController::class, 'index']);
    Route::post('categories', [CategoryController::class, 'store']);
    Route::put('categories/{category}', [CategoryController::class, 'update']);
    Route::delete('categories/{category}', [CategoryController::class, 'destroy']);

    // Produk (dibutuhkan keranjang F07)
    Route::get('products', [ProductController::class, 'index']);

    // F09 Pembayaran
    Route::get('orders/latest', [OrderController::class, 'latest']);
    Route::post('orders', [OrderController::class, 'store']);
    Route::post('orders/{order}/proof', [OrderController::class, 'proof']);
    Route::post('orders/{order}/verify', [OrderController::class, 'verify']); // simulasi admin (F10)

    // F13 Notifikasi
    Route::get('notifications', [NotificationController::class, 'index']);
    Route::post('notifications/read', [NotificationController::class, 'read']);
});
