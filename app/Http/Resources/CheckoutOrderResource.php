<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CheckoutOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $snapshot = is_array($this->address_snapshot) ? $this->address_snapshot : [];

        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'invoice_number' => $this->invoice_number
                ?? ('INV/'.($this->created_at?->format('Ymd') ?? now()->format('Ymd')).'/'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT)),
            'status' => $this->status,
            'subtotal' => (float) $this->subtotal,
            'shipping_cost' => (float) $this->shipping_cost,
            'discount_amount' => (float) ($this->discount_amount ?? 0),
            'total' => (float) $this->total,
            'shipping_courier' => $this->courier ?? $this->shipping_courier,
            'shipping_recipient' => $snapshot['recipient'] ?? $this->shipping_recipient,
            'shipping_phone' => $snapshot['phone'] ?? $this->shipping_phone,
            'shipping_address' => $snapshot['address'] ?? $this->shipping_address,
            'address_snapshot' => $snapshot,
            'payment_deadline' => $this->payment_deadline?->toIso8601String(),
        ];
    }
}
