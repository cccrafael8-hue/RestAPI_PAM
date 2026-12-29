<?php

namespace App\Services\Shipping;

use App\Models\ShippingCourier;

class ShippingService
{
    public function calculate(ShippingCourier $courier, int $totalWeightGrams): float
    {
        if ($totalWeightGrams <= 0) {
            return (float) $courier->rate_per_kg;
        }

        $billedKg = max(1, (int) ceil($totalWeightGrams / 1000));

        return (float) $courier->rate_per_kg * $billedKg;
    }
}