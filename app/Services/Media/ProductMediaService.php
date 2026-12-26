<?php

namespace App\Services\Media;

use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ProductMediaService
{
    /**
     * Simpan file gambar ke storage/app/public/products
     *
     * @param  array<int, UploadedFile>  $files
     */
    public function uploadImages(Product $product, array $files): void
    {
        $startOrder = (int) $product->images()->max('sort_order');

        foreach (array_values($files) as $index => $file) {
            $path = $file->store('products', 'public');

            $product->images()->create([
                'path' => $path,
                'sort_order' => $startOrder + $index + 1,
            ]);
        }
    }

    public function deleteImage(ProductImage $image): void
    {
        if (Storage::disk('public')->exists($image->path)) {
            Storage::disk('public')->delete($image->path);
        }

        $image->delete();
    }

    public function deleteAllForProduct(Product $product): void
    {
        foreach ($product->images as $image) {
            $this->deleteImage($image);
        }
    }
}