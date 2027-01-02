<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShippingCourier extends Model
{
    protected $fillable = [
        'code',
        'name',
        'rate_per_kg',
        'etd',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'rate_per_kg' => 'float',
            'is_active' => 'boolean',
        ];
    }
}
