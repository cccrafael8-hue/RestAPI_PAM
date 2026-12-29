<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CheckoutOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'invoice_number' => $this->invoice_number,
            'status' => $this->status,
            'subtotal' => (float) $this->subtotal,
            'shipping_cost' => (float) $this->shipping_cost,
            'discount_amount' => (float) $this->discount_amount,
            'total' => (float) $this->total,
            'shipping_courier' => $this->shipping_courier,
            'shipping_recipient' => $this->shipping_recipient,
            'shipping_phone' => $this->shipping_phone,
            'shipping_address' => $this->shipping_address,
            'payment_deadline' => $this->payment_deadline?->toIso8601String(),
        ];
    }
}