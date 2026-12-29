<?php

namespace App\Services\Cart;

use App\Models\Product;
use Illuminate\Support\Collection;

class CartValidationService
{
    /**
     * @param  array<int, array{product_id:int, qty:int, client_price?:float|int|null}>  $items
     * @return array{
     *   items: array<int, array<string, mixed>>,
     *   adjustments: array<int, array<string, mixed>>,
     *   has_adjustments: bool,
     *   adjustment_message: string|null,
     *   total_qty: int,
     *   total_weight_grams: int,
     *   subtotal: float
     * }
     */
    public function validateItems(array $items, bool $lockForUpdate = false): array
    {
        $productIds = collect($items)->pluck('product_id')->unique()->values();

        $query = Product::query()->whereIn('id', $productIds);
        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        /** @var Collection<int, Product> $products */
        $products = $query->get()->keyBy('id');

        $validatedItems = [];
        $adjustments = [];
        $totalQty = 0;
        $totalWeight = 0;
        $subtotal = 0.0;

        foreach ($items as $input) {
            $productId = (int) $input['product_id'];
            $requestedQty = (int) $input['qty'];
            $clientPrice = isset($input['client_price']) ? (float) $input['client_price'] : null;

            /** @var Product|null $product */
            $product = $products->get($productId);

            if (!$product || !$product->is_active || $product->stock <= 0) {
                $adjustments[] = [
                    'product_id' => $productId,
                    'product_name' => $product?->name ?? 'Produk',
                    'type' => 'out_of_stock',
                    'old_qty' => $requestedQty,
                    'new_qty' => 0,
                    'old_price' => $clientPrice ?? 0,
                    'new_price' => (float) ($product?->price ?? 0),
                    'available_stock' => (int) ($product?->stock ?? 0),
                    'message' => sprintf(
                        'Stok %s saat ini habis atau produk tidak tersedia.',
                        $product?->name ?? 'produk ini'
                    ),
                ];
                continue;
            }

            $finalQty = $requestedQty;
            $latestPrice = (float) $product->price;

            if ($requestedQty > $product->stock) {
                $finalQty = (int) $product->stock;
                $adjustments[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'type' => 'stock_changed',
                    'old_qty' => $requestedQty,
                    'new_qty' => $finalQty,
                    'old_price' => $clientPrice ?? $latestPrice,
                    'new_price' => $latestPrice,
                    'available_stock' => (int) $product->stock,
                    'message' => sprintf(
                        'Stok %s saat ini tersisa %d. Jumlah pesanan Anda disesuaikan otomatis atau ubah item sebelum membuat pesanan.',
                        $product->name,
                        $product->stock
                    ),
                ];
            } elseif ($clientPrice !== null && abs($clientPrice - $latestPrice) > 0.01) {
                $adjustments[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'type' => 'price_changed',
                    'old_qty' => $requestedQty,
                    'new_qty' => $finalQty,
                    'old_price' => $clientPrice,
                    'new_price' => $latestPrice,
                    'available_stock' => (int) $product->stock,
                    'message' => sprintf(
                        'Harga %s berubah menjadi Rp %s. Ringkasan pembayaran akan disesuaikan.',
                        $product->name,
                        number_format($latestPrice, 0, ',', '.')
                    ),
                ];
            }

            $lineSubtotal = $latestPrice * $finalQty;
            $lineWeight = ((int) $product->weight_grams) * $finalQty;

            $validatedItems[] = [
                'product' => $product,
                'product_id' => $product->id,
                'product_name' => $product->name,
                'price' => $latestPrice,
                'weight_grams' => (int) $product->weight_grams,
                'qty' => $finalQty,
                'subtotal' => $lineSubtotal,
            ];

            $totalQty += $finalQty;
            $totalWeight += $lineWeight;
            $subtotal += $lineSubtotal;
        }

        return [
            'items' => $validatedItems,
            'adjustments' => $adjustments,
            'has_adjustments' => !empty($adjustments),
            'adjustment_message' => $adjustments[0]['message'] ?? null,
            'total_qty' => $totalQty,
            'total_weight_grams' => $totalWeight,
            'subtotal' => $subtotal,
        ];
    }
}