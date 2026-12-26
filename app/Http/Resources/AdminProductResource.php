<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class AdminProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $firstImage = $this->whenLoaded('images', fn () => $this->images->first());

        return [
            'id' => $this->id,
            'category_id' => $this->category_id,
            'category_name' => $this->whenLoaded('category', fn () => $this->category?->name),
            'name' => $this->name,
            'description' => $this->description,
            'price' => (float) $this->price,
            'stock' => (int) $this->stock,
            'weight_grams' => (int) $this->weight_grams,
            'sold_count' => (int) ($this->sold_count ?? 0),
            'rating_avg' => (float) ($this->rating_avg ?? 0),
            'rating_count' => (int) ($this->rating_count ?? 0),
            'is_active' => (bool) $this->is_active,
            'image_url' => $firstImage ? Storage::disk('public')->url($firstImage->path) : null,
            'images' => $this->whenLoaded('images', fn () => $this->images->map(fn ($img) => [
                'id' => $img->id,
                'path' => $img->path,
                'url' => Storage::disk('public')->url($img->path),
                'sort_order' => (int) $img->sort_order,
            ])),
            'order_items_count' => (int) ($this->order_items_count ?? 0),
            'has_orders' => ((int) ($this->order_items_count ?? 0)) > 0,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}