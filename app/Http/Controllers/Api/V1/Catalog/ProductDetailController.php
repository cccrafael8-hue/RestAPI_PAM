<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * F06 - Detail Produk (publik, untuk pelanggan).
 */
class ProductDetailController extends Controller
{
    /**
     * Detail satu produk aktif beserta ringkasan rating dan ulasan terbaru.
     */
    public function show(Product $product): JsonResponse
    {
        abort_unless($product->is_active, 404);

        $product->load(['category', 'images']);

        $ratingAvg = (float) ($product->reviews()->avg('rating') ?? 0);
        $ratingCount = $product->reviews()->count();
        $soldCount = (int) $product->orderItems()
            ->whereHas('order', fn ($orderQuery) => $orderQuery->where('status', Order::STATUS_SELESAI))
            ->sum('quantity');

        $reviews = $product->reviews()
            ->with('user:id,name')
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn (Review $review) => $this->reviewPayload($review))
            ->all();

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $product->id,
                'category_id' => $product->category_id,
                'category_name' => $product->category?->name,
                'name' => $product->name,
                'description' => $product->description,
                'price' => (float) $product->price,
                'stock' => (int) $product->stock,
                'weight_grams' => (int) $product->weight_grams,
                'image_url' => $this->imageUrl($product->image_url),
                'images' => $product->images->map(fn ($image) => [
                    'id' => $image->id,
                    'image_url' => $this->imageUrl($image->image_url),
                    'is_primary' => (bool) $image->is_primary,
                    'sort_order' => (int) $image->sort_order,
                ])->all(),
                'is_active' => (bool) $product->is_active,
                'rating_avg' => round($ratingAvg, 2),
                'rating_count' => $ratingCount,
                'sold_count' => $soldCount,
                'reviews' => $reviews,
            ],
        ]);
    }

    /**
     * Daftar ulasan satu produk aktif (paginated).
     */
    public function reviews(Request $request, Product $product): JsonResponse
    {
        abort_unless($product->is_active, 404);

        $perPage = min(max((int) $request->integer('per_page', 10), 1), 50);

        $paginator = $product->reviews()
            ->with('user:id,name')
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => collect($paginator->items())
                ->map(fn (Review $review) => $this->reviewPayload($review))
                ->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function reviewPayload(Review $review): array
    {
        return [
            'id' => $review->id,
            'rating' => (int) $review->rating,
            'comment' => $review->comment,
            'created_at' => $review->created_at?->toIso8601String(),
            'user' => [
                'id' => $review->user?->id,
                'name' => $review->user?->name,
            ],
        ];
    }

    private function imageUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return Storage::disk('public')->url($path);
    }
}
