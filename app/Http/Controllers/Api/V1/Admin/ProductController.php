<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use App\Models\ProductImage;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    private const LOW_STOCK_THRESHOLD = 5;

    // Menampilkan semua produk
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));

        $products = Product::with(['category', 'images'])
            ->withCount('orderItems')
            ->when($search !== '', function ($query) use ($search) {
                $query->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($search).'%']);
            })
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Daftar produk berhasil diambil.',
            'data' => $products->map(
                fn($product) => $this->formatProduct($product)
            ),
        ]);
    }

    // Menambahkan produk baru

    public function store(Request $request)
    {
        $validated = $request->validate([
            'category_id' => ['required', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'gt:0'],
            'stock' => ['required', 'integer', 'min:0'],
            'weight_grams' => ['required', 'integer', 'gt:0'],
            'is_active' => ['sometimes', 'boolean'],

            'images' => ['nullable', 'array', 'max:10'],
            'images.*' => [
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
        ]);

        $uploadedPaths = [];

        try {
            $product = DB::transaction(function () use ($request, $validated, &$uploadedPaths) {
                unset($validated['images']);

                $product = Product::create($validated);

                if ($request->hasFile('images')) {
                    foreach ($request->file('images') as $index => $image) {
                        $path = $image->store('products', 'public');
                        $uploadedPaths[] = $path;

                        $product->images()->create([
                            'image_url' => $path,
                            'is_primary' => $index === 0,
                            'sort_order' => $index,
                        ]);
                    }

                    // Foto pertama menjadi foto utama.
                    $product->update([
                        'image_url' => $uploadedPaths[0],
                    ]);
                }

                return $product;
            });

            return response()->json([
                'message' => 'Produk berhasil ditambahkan.',
                'data' => $this->formatProduct($product->load('images')),
            ], 201);

        } catch (\Throwable $e) {
            foreach ($uploadedPaths as $path) {
                Storage::disk('public')->delete($path);
            }

            throw $e;
        }
    }

    // Menampilkan detail produk
    public function show(Product $product)
    {
        $product->load('category');
        $product->loadCount('orderItems');

        return response()->json([
            'success' => true,
            'data' => $this->formatProduct($product),
        ]);
    }

    // Mengubah produk

    public function update(Request $request, Product $product)
    {
        $validated = $request->validate([
            'category_id' => ['sometimes', 'required', 'exists:categories,id'],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['sometimes', 'required', 'numeric', 'gt:0'],
            'stock' => ['sometimes', 'required', 'integer', 'min:0'],
            'weight_grams' => ['sometimes', 'required', 'integer', 'gt:0'],
            'is_active' => ['sometimes', 'boolean'],

            'images' => ['nullable', 'array', 'max:10'],
            'images.*' => [
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
        ]);

        $uploadedPaths = [];

        try {
            $updatedProduct = DB::transaction(function () use ($request, $product, $validated, &$uploadedPaths) {
                unset($validated['images']);

                $product->update($validated);

                if ($request->hasFile('images')) {
                    foreach ($request->file('images') as $index => $image) {
                        $path = $image->store('products', 'public');
                        $uploadedPaths[] = $path;

                        $product->images()->create([
                            'image_url' => $path,
                            'is_primary' => $index === 0,
                            'sort_order' => $index,
                        ]);
                    }

                    // Pertahankan foto lama; foto pertama yang baru
                    // menjadi foto utama.
                    $product->update([
                        'image_url' => $uploadedPaths[0],
                    ]);

                    $product->images()
                        ->whereIn('image_url', $uploadedPaths)
                        ->update(['is_primary' => false]);

                    $product->images()
                        ->where('image_url', $uploadedPaths[0])
                        ->update(['is_primary' => true]);
                }

                return $product;
            });

            return response()->json([
                'message' => 'Produk berhasil diperbarui.',
                'data' => $updatedProduct->load('images'),
            ]);

        } catch (\Throwable $e) {
            foreach ($uploadedPaths as $path) {
                Storage::disk('public')->delete($path);
            }

            throw $e;
        }
    }

    // Menonaktifkan produk
    public function deactivate(Product $product)
    {
        $product->update(['is_active' => false]);

        return response()->json([
            'success' => true,
            'message' => 'Produk berhasil dinonaktifkan.',
        ]);
    }

    // Mengubah status aktif produk
    public function toggleStatus(Request $request, Product $product)
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $product->update([
            'is_active' => $validated['is_active'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Status produk berhasil diperbarui.',
            'data' => $this->formatProduct(
                $product->fresh('category')
            ),
        ]);
    }

    // Menghapus produk
    public function destroy(Product $product)
    {
        if ($product->orderItems()->exists()) {
            $product->update(['is_active' => false]);

            return response()->json([
                'success' => true,
                'message' => 'Produk dinonaktifkan karena memiliki riwayat pesanan.',
            ]);
        }

        $image = $product->getRawOriginal('image_url');

        if ($image) {
            Storage::disk('public')->delete($image);
        }

        $product->delete();

        return response()->json([
            'success' => true,
            'message' => 'Produk berhasil dihapus.',
        ]);
    }

    // Format URL gambar untuk respons API

    private function formatProduct(Product $product): array
    {
        return [
            'id' => $product->id,
            'category_id' => $product->category_id,
            'category_name' => $product->category?->name,
            'name' => $product->name,
            'description' => $product->description,
            'price' => $product->price,
            'stock' => $product->stock,
            'stock_status' => match (true) {
                (int) $product->stock <= 0 => 'out_of_stock',
                (int) $product->stock <= self::LOW_STOCK_THRESHOLD => 'low_stock',
                default => 'in_stock',
            },
            'is_low_stock' => (int) $product->stock > 0 && (int) $product->stock <= self::LOW_STOCK_THRESHOLD,
            'order_items_count' => (int) ($product->order_items_count ?? 0),
            'weight_grams' => $product->weight_grams,
            'image_url' => $product->image_url
                ? Storage::disk('public')->url($product->image_url)
                : null,
            'images' => $product->images->map(function ($image) {
                return [
                    'id' => $image->id,
                    'image_url' => Storage::disk('public')
                        ->url($image->image_url),
                    'is_primary' => $image->is_primary,
                    'sort_order' => $image->sort_order,
                ];
            })->values(),
            'is_active' => $product->is_active,
            'created_at' => $product->created_at,
            'updated_at' => $product->updated_at,
        ];
    }

}
