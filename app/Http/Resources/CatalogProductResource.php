<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class CatalogProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $firstImage = $this->relationLoaded('images') ? $this->images->first() : null;
        $latestReview = $this->relationLoaded('reviews') ? $this->reviews->first() : null;

        $primaryPath = $firstImage?->image_url ?? $firstImage?->path ?? $this->image_url;

        return [
            'id' => $this->id,
            'category_id' => $this->category_id,
            'category_name' => $this->relationLoaded('category') ? $this->category?->name : null,
            'name' => $this->name,
            'description' => $this->description,
            'price' => (float) $this->price,
            'stock' => (int) $this->stock,
            'weight_grams' => (int) $this->weight_grams,
            'sold_count' => (int) ($this->sold_count_sum ?? $this->sold_count ?? 0),
            'rating_avg' => round((float) ($this->reviews_avg_rating ?? $this->rating_avg ?? 0), 1),
            'rating_count' => (int) ($this->reviews_count ?? $this->rating_count ?? 0),
            'image_url' => $this->resolveUrl($primaryPath),
            'images' => $this->whenLoaded('images', fn() => $this->images->map(fn($img) => [
                'id' => $img->id,
                'url' => $this->resolveUrl($img->image_url ?? $img->path),
                'image_url' => $this->resolveUrl($img->image_url ?? $img->path),
                'sort_order' => (int) $img->sort_order,
            ])),
            'latest_review' => $latestReview ? [
                'reviewer_name' => $latestReview->user?->name ?? 'Pembeli',
                'rating' => (int) $latestReview->rating,
                'comment' => $latestReview->comment,
            ] : null,
        ];
    }

    private function resolveUrl(?string $path): ?string
    {
        if (!$path) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return Storage::disk('public')->url($path);
    }
}
