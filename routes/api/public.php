<?php

use App\Http\Controllers\Api\V1\Public\CatalogController;
use App\Models\ShippingCourier;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/public')->group(function () {
    Route::get('/categories', [CatalogController::class, 'categories']);
    Route::get('/products', [CatalogController::class, 'products']);
    Route::get('/products/{id}', [CatalogController::class, 'show']);

    Route::get('/couriers', function () {
        return response()->json([
            'success' => true,
            'data' => ShippingCourier::query()
                ->where('is_active', true)
                ->orderBy('rate_per_kg')
                ->get(['id', 'code', 'name', 'rate_per_kg', 'etd']),
        ]);
    });
});