<?php

use App\Http\Controllers\Api\V1\Admin\CategoryController;
use App\Http\Controllers\Api\V1\Admin\DashboardController;
use App\Http\Controllers\Api\V1\Admin\OrderStatusController;
use App\Http\Controllers\Api\V1\Admin\PaymentVerificationController;
use App\Http\Controllers\Api\V1\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Catalog\CatalogController;
use App\Http\Controllers\Api\V1\Catalog\ProductDetailController;
use App\Http\Controllers\Api\V1\Customer\AddressController;
use App\Http\Controllers\Api\V1\Customer\InvoiceController;
use App\Http\Controllers\Api\V1\Customer\OrderController;
use App\Http\Controllers\Api\V1\Customer\OrderHistoryController;
use App\Http\Controllers\Api\V1\Customer\ProfileController;
use App\Http\Controllers\Api\V1\Customer\ReviewController;
use App\Http\Controllers\Api\V1\Public\ProductController;
use App\Http\Controllers\Api\V1\Shared\NotificationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| F01 - Registrasi & Login
|--------------------------------------------------------------------------
*/
// Tukar ID token Firebase dengan token API
Route::post('/auth/firebase', [AuthController::class, 'firebase']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
});

/*
|--------------------------------------------------------------------------
| Publik (tanpa login)
|--------------------------------------------------------------------------
*/
// F06 - Detail Produk
Route::get('/v1/products/{product}', [ProductDetailController::class, 'show']);
Route::get('/v1/products/{product}/reviews', [ProductDetailController::class, 'reviews']);

// Daftar produk untuk keranjang (F07)
Route::get('/v1/products', [ProductController::class, 'index']);

/*
|--------------------------------------------------------------------------
| Admin (wajib login + role admin)
|--------------------------------------------------------------------------
*/
Route::prefix('v1/admin')->middleware(['auth:sanctum', 'role:admin'])->group(function () {

    // F16 - Dashboard Penjualan
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // F03 - Kelola Kategori
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::post('/categories', [CategoryController::class, 'store']);
    Route::put('/categories/{category}', [CategoryController::class, 'update']);
    Route::delete('/categories/{category}', [CategoryController::class, 'destroy']);

    // F04 - Kelola Produk
    Route::get('/products', [AdminProductController::class, 'index']);
    Route::post('/products', [AdminProductController::class, 'store']);
    Route::get('/products/{product}', [AdminProductController::class, 'show']);
    Route::put('/products/{product}', [AdminProductController::class, 'update']);
    Route::patch('/products/{product}/deactivate', [AdminProductController::class, 'deactivate']);
    Route::patch('/products/{product}/toggle-status', [AdminProductController::class, 'toggleStatus']);
    Route::delete('/products/{product}', [AdminProductController::class, 'destroy']);

    // F11 - Kelola Status Pesanan
    Route::get('/orders', [OrderStatusController::class, 'index']);
    Route::get('/orders/{order}', [OrderStatusController::class, 'show']);
    Route::put('/orders/{order}/status', [OrderStatusController::class, 'updateStatus']);
});

/*
|--------------------------------------------------------------------------
| Pelanggan (wajib login)
|--------------------------------------------------------------------------
*/
Route::prefix('v1')->middleware('auth:sanctum')->group(function () {

    // F08 - Validasi keranjang sebelum checkout
    Route::post('/cart/validate', [OrderController::class, 'validateCart']);

    // F09 - Pembayaran Pesanan & F12 - Riwayat dan Lacak Pesanan
    Route::get('/orders', [OrderHistoryController::class, 'index']);
    Route::get('/orders/latest', [OrderController::class, 'latest']);
    Route::post('/orders', [OrderController::class, 'store']);
    Route::get('/orders/{order}', [OrderHistoryController::class, 'show']);
    Route::post('/orders/{order}/proof', [OrderController::class, 'proof']);
    Route::post('/orders/{order}/confirm', [OrderHistoryController::class, 'confirmReceived']);
    Route::post('/orders/{order}/confirm-received', [OrderHistoryController::class, 'confirmReceived']);
    Route::post('/orders/{order}/cancel', [OrderHistoryController::class, 'cancel']);
    Route::post('/orders/{order}/verify', [OrderController::class, 'verify']); // simulasi admin (F10)

    // F13 - Notifikasi
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read', [NotificationController::class, 'read']);
    Route::post('/device-token', [NotificationController::class, 'saveToken']);

    // F14 - Ulasan & Rating Produk
    Route::get('/order-items/{orderItem}/review', [ReviewController::class, 'show']);
    Route::post('/order-items/{orderItem}/review', [ReviewController::class, 'store']);
});

// F05 - Katalog & Pencarian Produk (publik)
Route::get('/v1/catalog', [CatalogController::class, 'index']);
Route::get('/v1/categories', [CatalogController::class, 'categories']);

// F02 - Kelola Profil & Alamat (pelanggan)
Route::prefix('v1')->middleware('auth:sanctum')->group(function () {
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::post('/profile/photo', [ProfileController::class, 'uploadPhoto']);

    Route::get('/addresses', [AddressController::class, 'index']);
    Route::post('/addresses', [AddressController::class, 'store']);
    Route::get('/addresses/{address}', [AddressController::class, 'show']);
    Route::put('/addresses/{address}', [AddressController::class, 'update']);
    Route::delete('/addresses/{address}', [AddressController::class, 'destroy']);
    Route::put('/addresses/{address}/default', [AddressController::class, 'setDefault']);

    // F15 - Invoice pesanan milik pelanggan
    Route::get('/orders/{order}/invoice', [InvoiceController::class, 'show']);
});

// F10 - Verifikasi Pembayaran (admin)
Route::prefix('v1/admin')->middleware(['auth:sanctum', 'role:admin'])->group(function () {
    Route::get('/payments', [PaymentVerificationController::class, 'index']);
    Route::get('/payments/{payment}', [PaymentVerificationController::class, 'show']);
    Route::post('/payments/{payment}/approve', [PaymentVerificationController::class, 'approve']);
    Route::post('/payments/{payment}/reject', [PaymentVerificationController::class, 'reject']);
});

/*
|--------------------------------------------------------------------------
| F05 - Katalog Publik & F08 - Checkout Pelanggan
|--------------------------------------------------------------------------
*/
require __DIR__ . '/api/public.php';

Route::middleware('auth:sanctum')->group(function () {
    require __DIR__ . '/api/customer.php';
});
