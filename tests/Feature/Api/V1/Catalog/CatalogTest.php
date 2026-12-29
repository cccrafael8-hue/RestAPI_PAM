<?php

namespace Tests\Feature\Api\V1\Catalog;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    private function makeProduct(array $attributes = []): Product
    {
        return Product::create(array_merge([
            'name' => 'Beras Premium 5kg',
            'description' => 'Beras pulen pilihan.',
            'price' => 75000,
            'stock' => 10,
            'weight_grams' => 5000,
            'image_url' => 'products/beras.jpg',
            'is_active' => true,
        ], $attributes));
    }

    public function test_catalog_lists_only_active_products_with_summary(): void
    {
        $category = Category::create(['name' => 'Sembako', 'is_active' => true]);
        $product = $this->makeProduct(['category_id' => $category->id]);
        $this->makeProduct(['name' => 'Produk Nonaktif', 'is_active' => false]);

        $user = User::factory()->create(['role' => 'customer']);
        $order = Order::create([
            'order_number' => 'NM-'.uniqid(),
            'user_id' => $user->id,
            'status' => Order::STATUS_SELESAI,
            'subtotal' => 150000,
            'total' => 150000,
        ]);
        $item = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'price' => 75000,
            'quantity' => 2,
            'subtotal' => 150000,
        ]);
        Review::create([
            'order_item_id' => $item->id,
            'product_id' => $product->id,
            'user_id' => $user->id,
            'rating' => 5,
            'comment' => 'Bagus.',
        ]);

        $this->getJson('/api/v1/catalog')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Beras Premium 5kg')
            ->assertJsonPath('data.0.price', 75000)
            ->assertJsonPath('data.0.category.name', 'Sembako')
            ->assertJsonPath('data.0.rating_avg', 5)
            ->assertJsonPath('data.0.rating_count', 1)
            ->assertJsonPath('data.0.sold_count', 2)
            ->assertJsonPath('meta.total', 1);

        $imageUrl = $this->getJson('/api/v1/catalog')->json('data.0.image_url');
        $this->assertStringStartsWith('http', $imageUrl);
        $this->assertStringEndsWith('/storage/products/beras.jpg', $imageUrl);
    }

    public function test_catalog_search_filter_and_sort(): void
    {
        $sembako = Category::create(['name' => 'Sembako', 'is_active' => true]);
        $minuman = Category::create(['name' => 'Minuman', 'is_active' => true]);
        $this->makeProduct(['name' => 'Beras Premium', 'price' => 75000, 'category_id' => $sembako->id]);
        $this->makeProduct(['name' => 'Kopi Bubuk', 'price' => 20000, 'category_id' => $minuman->id]);
        $this->makeProduct(['name' => 'Teh Melati', 'price' => 10000, 'category_id' => $minuman->id]);

        $this->getJson('/api/v1/catalog?search=beras')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Beras Premium');

        $this->getJson("/api/v1/catalog?category_id={$minuman->id}&sort=termurah")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Teh Melati')
            ->assertJsonPath('data.1.name', 'Kopi Bubuk');

        $this->getJson('/api/v1/catalog?min_price=15000&max_price=30000')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Kopi Bubuk');

        $this->getJson('/api/v1/catalog?sort=terbaru')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Teh Melati');
    }

    public function test_catalog_uses_first_gallery_image_when_image_url_empty(): void
    {
        $product = $this->makeProduct(['image_url' => null]);
        ProductImage::create([
            'product_id' => $product->id,
            'image_url' => 'products/galeri.jpg',
            'is_primary' => true,
            'sort_order' => 0,
        ]);

        $imageUrl = $this->getJson('/api/v1/catalog')->assertOk()->json('data.0.image_url');
        $this->assertStringEndsWith('/storage/products/galeri.jpg', $imageUrl);
    }

    public function test_categories_include_active_product_count(): void
    {
        $category = Category::create(['name' => 'Sembako', 'is_active' => true]);
        $this->makeProduct(['category_id' => $category->id]);
        $this->makeProduct(['name' => 'Nonaktif', 'category_id' => $category->id, 'is_active' => false]);

        $this->getJson('/api/v1/categories')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Sembako')
            ->assertJsonPath('data.0.products_count', 1);
    }

    public function test_old_products_endpoint_unchanged(): void
    {
        $this->makeProduct();

        $this->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.name', 'Beras Premium 5kg')
            ->assertJsonPath('0.price', 75000);
    }
}
