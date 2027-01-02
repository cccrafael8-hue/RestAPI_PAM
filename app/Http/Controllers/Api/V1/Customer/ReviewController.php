<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * F14 - Ulasan & Rating Produk (pelanggan).
 *
 * Aturan PRD: ulasan hanya untuk produk pada pesanan berstatus Selesai,
 * satu ulasan per item pesanan, rating bilangan bulat 1-5.
 */
class ReviewController extends Controller
{
    /**
     * Lihat ulasan milik sendiri untuk satu item pesanan (null bila belum ada).
     */
    public function show(Request $request, OrderItem $orderItem): JsonResponse
    {
        $this->ensureOwner($request, $orderItem);

        $review = $orderItem->review()->with('user:id,name')->first();

        return response()->json([
            'success' => true,
            'data' => $review ? $this->reviewPayload($review) : null,
        ]);
    }

    /**
     * Kirim ulasan untuk satu item pesanan yang sudah Selesai.
     */
    public function store(Request $request, OrderItem $orderItem): JsonResponse
    {
        $this->ensureOwner($request, $orderItem);

        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($orderItem->order->status !== Order::STATUS_SELESAI) {
            return response()->json([
                'success' => false,
                'message' => 'Ulasan hanya dapat diberikan untuk pesanan yang sudah selesai.',
            ], 422);
        }

        if ($orderItem->review()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Produk pada pesanan ini sudah pernah diulas.',
            ], 409);
        }

        $attributes = [
            'order_item_id' => $orderItem->id,
            'product_id' => $orderItem->product_id,
            'user_id' => $request->user()->id,
            'rating' => $validated['rating'],
            'comment' => $validated['comment'] ?? null,
        ];

        if (Schema::hasColumn('reviews', 'order_id')) {
            $attributes['order_id'] = $orderItem->order_id;
        }

        $review = Review::create($attributes);

        $review->load('user:id,name');

        $product = $orderItem->product;
        $ratingAvg = round((float) ($product->reviews()->avg('rating') ?? 0), 2);
        $ratingCount = $product->reviews()->count();

        $productUpdates = [];
        if (Schema::hasColumn('products', 'rating_avg')) {
            $productUpdates['rating_avg'] = $ratingAvg;
        }
        if (Schema::hasColumn('products', 'rating_count')) {
            $productUpdates['rating_count'] = $ratingCount;
        }
        if ($productUpdates !== []) {
            $product->forceFill($productUpdates)->save();
        }

        return response()->json([
            'success' => true,
            'message' => 'Ulasan berhasil dikirim.',
            'data' => array_merge($this->reviewPayload($review), [
                'product_id' => $product->id,
                'rating_avg' => $ratingAvg,
                'rating_count' => $ratingCount,
            ]),
        ], 201);
    }

    private function ensureOwner(Request $request, OrderItem $orderItem): void
    {
        $orderItem->loadMissing('order');

        abort_unless(
            $orderItem->order && $orderItem->order->user_id === $request->user()->id,
            403,
            'Anda tidak memiliki akses ke pesanan ini.'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function reviewPayload(Review $review): array
    {
        return [
            'id' => $review->id,
            'order_item_id' => $review->order_item_id,
            'product_id' => $review->product_id,
            'rating' => (int) $review->rating,
            'comment' => $review->comment,
            'created_at' => $review->created_at?->toIso8601String(),
            'user' => [
                'id' => $review->user?->id,
                'name' => $review->user?->name,
            ],
        ];
    }
}
