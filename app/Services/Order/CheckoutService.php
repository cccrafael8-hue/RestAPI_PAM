<?php

namespace App\Services\Order;

use App\Models\Address;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusLog;
use App\Models\ShippingCourier;
use App\Models\User;
use App\Models\Voucher;
use App\Services\Cart\CartValidationService;
use App\Services\Shipping\ShippingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public function __construct(
        private readonly CartValidationService $cartValidation,
        private readonly ShippingService $shippingService,
    ) {
    }

    public function preview(User $user, array $payload): array
    {
        $courier = ShippingCourier::query()
            ->where('code', $payload['courier_code'])
            ->where('is_active', true)
            ->firstOrFail();

        $cart = $this->cartValidation->validateItems($payload['items'], lockForUpdate: false);
        $shippingCost = $this->shippingService->calculate($courier, $cart['total_weight_grams']);

        [$voucher, $discount] = $this->resolveVoucher(
            $payload['voucher_code'] ?? null,
            $cart['subtotal'],
        );

        $total = max(0, $cart['subtotal'] + $shippingCost - $discount);

        return [
            'total_qty' => $cart['total_qty'],
            'total_weight_grams' => $cart['total_weight_grams'],
            'subtotal' => $cart['subtotal'],
            'shipping_cost' => $shippingCost,
            'discount_amount' => $discount,
            'total' => $total,
            'voucher' => $voucher ? [
                'code' => $voucher->code,
                'discount_type' => $voucher->discount_type,
                'discount_amount' => $discount,
            ] : null,
            'has_adjustments' => $cart['has_adjustments'],
            'adjustments' => $cart['adjustments'],
            'adjustment_message' => $cart['adjustment_message'],
        ];
    }

    /**
     * Mengembalikan:
     * - ['conflict' => true, 'message' => ..., 'adjustments' => [...]] jika stok/harga berubah
     * - ['conflict' => false, 'order' => Order] jika pesanan berhasil dibuat
     */
    public function createOrder(User $user, array $payload): array
    {
        return DB::transaction(function () use ($user, $payload) {
            $address = Address::query()
                ->where('id', $payload['address_id'])
                ->where('user_id', $user->id)
                ->firstOrFail();

            $courier = ShippingCourier::query()
                ->where('code', $payload['courier_code'])
                ->where('is_active', true)
                ->firstOrFail();

            $cart = $this->cartValidation->validateItems($payload['items'], lockForUpdate: true);

            if ($cart['has_adjustments']) {
                return [
                    'conflict' => true,
                    'message' => $cart['adjustment_message']
                        ?? 'Stok atau harga produk berubah. Silakan sesuaikan pesanan Anda.',
                    'adjustments' => $cart['adjustments'],
                ];
            }

            if (empty($cart['items'])) {
                throw ValidationException::withMessages([
                    'items' => ['Tidak ada produk valid yang dapat di-checkout.'],
                ]);
            }

            $shippingCost = $this->shippingService->calculate($courier, $cart['total_weight_grams']);

            [$voucher, $discount] = $this->resolveVoucher(
                $payload['voucher_code'] ?? null,
                $cart['subtotal'],
                lockForUpdate: true,
            );

            $total = max(0, $cart['subtotal'] + $shippingCost - $discount);
            $datePart = now()->format('Ymd');
            $suffix = strtoupper(Str::random(4));

            $order = Order::create([
                'order_number' => "ORD-{$datePart}-{$suffix}",
                'invoice_number' => "INV/{$datePart}/{$suffix}",
                'user_id' => $user->id,
                'status' => 'pending_payment',
                'shipping_recipient' => $address->recipient_name,
                'shipping_phone' => $address->phone,
                'shipping_address' => $address->full_address,
                'shipping_courier' => $courier->name,
                'subtotal' => $cart['subtotal'],
                'shipping_cost' => $shippingCost,
                'discount_amount' => $discount,
                'total' => $total,
                'payment_deadline' => now()->addHours(24),
                'notes' => $payload['notes'] ?? null,
            ]);

            foreach ($cart['items'] as $item) {
                $product = $item['product'];
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'product_name' => $item['product_name'],
                    'price' => $item['price'],
                    'weight_grams' => $item['weight_grams'],
                    'qty' => $item['qty'],
                    'subtotal' => $item['subtotal'],
                ]);

                $product->decrement('stock', $item['qty']);
            }

            if ($voucher) {
                $voucher->increment('used_count');
            }

            OrderStatusLog::create([
                'order_id' => $order->id,
                'from_status' => null,
                'to_status' => 'pending_payment',
                'note' => 'Pesanan dibuat, menunggu pembayaran dalam 24 jam.',
                'changed_by' => $user->id,
            ]);

            return [
                'conflict' => false,
                'order' => $order->load('items'),
            ];
        });
    }

    /**
     * @return array{0: Voucher|null, 1: float}
     */
    private function resolveVoucher(
        ?string $code,
        float $subtotal,
        bool $lockForUpdate = false,
    ): array {
        if (!$code || trim($code) === '') {
            return [null, 0.0];
        }

        $query = Voucher::query()
            ->whereRaw('UPPER(code) = ?', [strtoupper(trim($code))])
            ->where('is_active', true);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        /** @var Voucher|null $voucher */
        $voucher = $query->first();
        if (!$voucher) {
            return [null, 0.0];
        }

        if ($voucher->expired_at && $voucher->expired_at->isPast()) {
            return [null, 0.0];
        }

        if ($voucher->quota !== null && ($voucher->used_count ?? 0) >= $voucher->quota) {
            return [null, 0.0];
        }

        if ($subtotal < (float) ($voucher->min_purchase ?? 0)) {
            return [null, 0.0];
        }

        $discount = $voucher->discount_type === 'percentage'
            ? ($subtotal * ((float) $voucher->value / 100))
            : (float) $voucher->value;

        return [$voucher, min($subtotal, max(0.0, $discount))];
    }
}