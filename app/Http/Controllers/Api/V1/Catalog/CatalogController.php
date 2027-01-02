<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * F05 - Katalog & Pencarian Produk (publik, untuk pelanggan).
 *
 * Endpoint ini terpisah dari GET /api/v1/products lama yang dipakai
 * keranjang F07, jadi format endpoint lama tidak berubah.
 */
class CatalogController extends Controller
{
    /**
     * Daftar produk aktif dengan pencarian, filter, dan pengurutan.
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'search' => 'nullable|string|max:100',
            'category_id' => 'nullable|integer',
            'min_price' => 'nullable|numeric|min:0',
            'max_price' => 'nullable|numeric|min:0',
            'sort' => 'nullable|in:terbaru,termurah,terlaris',
            'per_page' => 'nullable|integer|min:1',
        ]);

        $perPage = min((int) ($data['per_page'] ?? 10), 50);

        $query = Product::query()
            ->where('is_active', true)
            ->with(['category:id,name', 'images'])
            ->withCount('reviews')
            ->withAvg('reviews', 'rating')
            ->withSum(['orderItems as sold_count_sum' => function ($orderItemQuery) {
                $orderItemQuery->whereHas('order', fn ($orderQuery) => $orderQuery->where('status', Order::STATUS_SELESAI));
            }], 'quantity');

        if (! empty($data['search'])) {
            $query->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($data['search']).'%']);
        }

        if (! empty($data['category_id'])) {
            $query->where('category_id', $data['category_id']);
        }

        if (isset($data['min_price'])) {
            $query->where('price', '>=', $data['min_price']);
        }

        if (isset($data['max_price'])) {
            $query->where('price', '<=', $data['max_price']);
        }

        match ($data['sort'] ?? 'terbaru') {
            'termurah' => $query->orderBy('price')->orderByDesc('id'),
            'terlaris' => $query->orderByDesc('sold_count_sum')->orderByDesc('id'),
            default => $query->latest('id'),
        };

        $paginator = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => collect($paginator->items())
                ->map(fn (Product $product) => $this->productPayload($product))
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
     * Daftar kategori beserta jumlah produk aktifnya (untuk chip filter).
     */
    public function categories(): JsonResponse
    {
        $categories = Category::query()
            ->withCount(['products' => fn ($query) => $query->where('is_active', true)])
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $categories->map(fn (Category $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'products_count' => (int) $category->products_count,
            ])->all(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function productPayload(Product $product): array
    {
        $image = $product->image_url ?: $product->images->first()?->image_url;

        return [
            'id' => $product->id,
            'name' => $product->name,
            'price' => (int) $product->price,
            'stock' => (int) $product->stock,
            'image_url' => $this->imageUrl($image),
            'category' => $product->category ? [
                'id' => $product->category->id,
                'name' => $product->category->name,
            ] : null,
            'rating_avg' => round((float) ($product->reviews_avg_rating ?? 0), 1),
            'rating_count' => (int) $product->reviews_count,
            'sold_count' => (int) ($product->sold_count_sum ?? 0),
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
