<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\CatalogProductResource;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function categories(): JsonResponse
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json([
            'success' => true,
            'data' => $categories,
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        $query = Product::query()
            ->where('is_active', true)
            ->with(['category:id,name', 'images'])
            ->withCount('reviews')
            ->withAvg('reviews', 'rating')
            ->withSum(['orderItems as sold_count_sum' => function ($orderItemQuery) {
                $orderItemQuery->whereHas('order', fn ($orderQuery) => $orderQuery->where('status', Order::STATUS_SELESAI));
            }], 'quantity');

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where('name', 'ilike', "%{$search}%");
        }

        if ($categoryId = $request->query('category_id')) {
            $query->where('category_id', (int) $categoryId);
        }

        if ($minPrice = $request->query('min_price')) {
            $query->where('price', '>=', (float) $minPrice);
        }

        if ($maxPrice = $request->query('max_price')) {
            $query->where('price', '<=', (float) $maxPrice);
        }

        match ($request->query('sort', 'latest')) {
            'cheapest' => $query->orderBy('price', 'asc'),
            'best_selling' => $query->orderByDesc('sold_count_sum'),
            default => $query->orderByDesc('id'),
        };

        $products = $query->paginate(20);

        return response()->json([
            'success' => true,
            'data' => CatalogProductResource::collection($products),
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $product = Product::query()
            ->where('is_active', true)
            ->with([
                'category:id,name',
                'images',
                'reviews' => fn($q) => $q->with('user:id,name')->latest()->limit(1),
            ])
            ->withCount('reviews')
            ->withAvg('reviews', 'rating')
            ->withSum(['orderItems as sold_count_sum' => function ($orderItemQuery) {
                $orderItemQuery->whereHas('order', fn ($orderQuery) => $orderQuery->where('status', Order::STATUS_SELESAI));
            }], 'quantity')
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => new CatalogProductResource($product),
        ]);
    }
}