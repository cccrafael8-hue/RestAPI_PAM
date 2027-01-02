<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Voucher extends Model
{
    protected $fillable = [
        'code',
        'discount_type',
        'value',
        'min_purchase',
        'quota',
        'used_count',
        'expired_at',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'float',
            'min_purchase' => 'float',
            'quota' => 'integer',
            'used_count' => 'integer',
            'expired_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }
}
