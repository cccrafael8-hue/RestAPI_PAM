<?php

use App\Http\Controllers\Api\V1\Admin\ProductController as AdminProductController;
use App\Models\Category;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Kreait\Laravel\Firebase\Facades\Firebase;

// Login: tukar ID token Firebase dengan token API
Route::post('/auth/firebase', function (Request $request) {
    $request->validate(['id_token' => 'required|string']);

    try {
        $token = Firebase::auth()->verifyIdToken($request->id_token);
    } catch (\Throwable $e) {
        report($e);
        return response()->json(['message' => 'Token tidak valid'], 401);
    }

    $email = $token->claims()->get('email');

    $user = User::firstOrCreate(
        ['firebase_uid' => $token->claims()->get('sub')],
        [
            'name' => $token->claims()->get('name') ?? $email,
            'email' => $email,
            'password' => Str::random(40),
        ]
    );

    return response()->json([
        'token' => $user->createToken('flutter')->plainTextToken,
        'user' => $user,
    ]);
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