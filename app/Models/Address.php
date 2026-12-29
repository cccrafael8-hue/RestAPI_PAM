<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * F02 - Alamat pengiriman milik pelanggan.
 */
class Address extends Model
{
    protected $fillable = [
        'user_id',
        'province',
        'label',
        'recipient_name',
        'phone',
        'address',
        'city',
        'district',
        'postal_code',
        'latitude',
        'longitude',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'is_default' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
