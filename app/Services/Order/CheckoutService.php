<?php

namespace App\Services\Order;

use App\Models\Address;
use App\Models\Notification;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusLog;
use App\Models\ShippingCourier;
use App\Models\User;
use App\Models\Voucher;
use App\Services\Cart\CartValidationService;
use App\Services\Shipping\ShippingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    /** @var array<string, array{code: string, name: string, rate_per_kg: float, etd: string}> */
    private const DEFAULT_COURIERS = [
        'jne' => ['code' => 'JNE', 'name' => 'JNE Reguler', 'rate_per_kg' => 18000, 'etd' => '2-3 hari'],
        'jne_reg' => ['code' => 'JNE_REG', 'name' => 'JNE Reguler', 'rate_per_kg' => 18000, 'etd' => '2-3 hari'],
        'jnt' => ['code' => 'JNT', 'name' => 'J&T Express', 'rate_per_kg' => 17000, 'etd' => '2-3 hari'],
        'sicepat' => ['code' => 'SICEPAT', 'name' => 'SiCepat REG', 'rate_per_kg' => 16000, 'etd' => '2-4 hari'],
        'anteraja' => ['code' => 'ANTERAJA', 'name' => 'AnterAja Reguler', 'rate_per_kg' => 15000, 'etd' => '2-4 hari'],
        'pos' => ['code' => 'POS', 'name' => 'POS Indonesia', 'rate_per_kg' => 14000, 'etd' => '3-5 hari'],
    ];

    public function __construct(
        private readonly CartValidationService $cartValidation,
        private readonly ShippingService $shippingService,
    ) {
    }

    public function preview(User $user, array $payload): array
    {
        $courier = $this->resolveCourier($payload['courier_code']);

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

            $courier = $this->resolveCourier($payload['courier_code']);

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
            $suffix = strtoupper(Str::random(6));

            $addressSnapshot = [
                'recipient' => $address->recipient_name,
                'phone' => $address->phone,
                'address' => $address->address,
                'province' => $address->province,
                'city' => $address->city,
                'district' => $address->district,
                'postal_code' => $address->postal_code,
                'latitude' => $address->latitude !== null ? (float) $address->latitude : null,
                'longitude' => $address->longitude !== null ? (float) $address->longitude : null,
            ];

            $order = Order::create([
                'order_number' => "ORD-{$datePart}-{$suffix}",
                'user_id' => $user->id,
                'status' => Order::STATUS_MENUNGGU_PEMBAYARAN,
                'address_snapshot' => $addressSnapshot,
                'courier' => $courier->name,
                'subtotal' => $cart['subtotal'],
                'shipping_cost' => $shippingCost,
                'total' => $total,
                'payment_deadline' => now()->addHours(24),
            ]);

            foreach ($cart['items'] as $item) {
                $product = $item['product'];
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'product_name' => $item['product_name'],
                    'price' => $item['price'],
                    'quantity' => $item['qty'],
                    'subtotal' => $item['subtotal'],
                ]);

                $product->decrement('stock', $item['qty']);
            }

            if ($voucher) {
                $voucher->increment('used_count');
            }

            OrderStatusLog::create([
                'order_id' => $order->id,
                'status' => Order::STATUS_MENUNGGU_PEMBAYARAN,
                'note' => 'Pesanan dibuat, menunggu pembayaran dalam 24 jam.',
                'changed_by' => $user->id,
            ]);

            Notification::create([
                'user_id' => $user->id,
                'title' => 'Pesanan Dibuat',
                'body' => "Bayar {$order->order_number} dalam 24 jam.",
                'type' => 'order',
                'reference_id' => $order->id,
            ]);

            return [
                'conflict' => false,
                'order' => $order->load('items'),
            ];
        });
    }

    private function resolveCourier(string $code): ShippingCourier
    {
        $normalized = strtolower(trim($code));

        if (Schema::hasTable('shipping_couriers')) {
            $courier = ShippingCourier::query()
                ->whereRaw('LOWER(code) = ?', [$normalized])
                ->where('is_active', true)
                ->first();

            if ($courier) {
                return $courier;
            }
        }

        if (isset(self::DEFAULT_COURIERS[$normalized])) {
            return new ShippingCourier(self::DEFAULT_COURIERS[$normalized]);
        }

        throw ValidationException::withMessages([
            'courier_code' => ['Jasa kirim yang dipilih tidak tersedia.'],
        ]);
    }

    /**
     * @return array{0: Voucher|null, 1: float}
     */
    private function resolveVoucher(
        ?string $code,
        float $subtotal,
        bool $lockForUpdate = false,
    ): array {
        if (! $code || trim($code) === '' || ! Schema::hasTable('vouchers')) {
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
        if (! $voucher) {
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
