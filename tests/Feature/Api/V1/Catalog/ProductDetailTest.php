<?php

namespace Tests\Feature\Api\V1\Catalog;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductDetailTest extends TestCase
{
    use RefreshDatabase;

    private function makeProduct(array $attributes = []): Product
    {
        $category = Category::create(['name' => 'Sembako', 'is_active' => true]);

        return Product::create(array_merge([
            'category_id' => $category->id,
            'name' => 'Beras Premium 5kg',
            'description' => 'Beras pulen pilihan.',
            'price' => 75000,
            'stock' => 10,
            'weight_grams' => 5000,
            'image_url' => 'products/beras.jpg',
            'is_active' => true,
        ], $attributes));
    }

    private function makeReview(Product $product, User $user, int $rating): Review
    {
        $order = Order::create([
            'order_number' => 'NM-'.uniqid(),
            'user_id' => $user->id,
            'status' => Order::STATUS_SELESAI,
            'subtotal' => $product->price,
            'total' => $product->price,
        ]);

        $item = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'price' => $product->price,
            'quantity' => 2,
            'subtotal' => $product->price * 2,
        ]);

        return Review::create([
            'order_item_id' => $item->id,
            'product_id' => $product->id,
            'user_id' => $user->id,
            'rating' => $rating,
            'comment' => 'Bagus.',
        ]);
    }

    public function test_detail_shows_product_with_rating_summary_and_reviews(): void
    {
        $product = $this->makeProduct();
        $product->images()->create([
            'image_url' => 'products/beras-1.jpg',
            'is_primary' => true,
            'sort_order' => 1,
        ]);

        $this->makeReview($product, User::factory()->create(), 5);
        $this->makeReview($product, User::factory()->create(), 3);

        $this->getJson("/api/v1/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Beras Premium 5kg')
            ->assertJsonPath('data.category_name', 'Sembako')
            ->assertJsonPath('data.stock', 10)
            ->assertJsonPath('data.weight_grams', 5000)
            ->assertJsonPath('data.rating_count', 2)
            ->assertJsonPath('data.sold_count', 4)
            ->assertJsonCount(1, 'data.images')
            ->assertJsonCount(2, 'data.reviews');
    }

    public function test_inactive_product_returns_404(): void
    {
        $product = $this->makeProduct(['is_active' => false]);

        $this->getJson("/api/v1/products/{$product->id}")->assertNotFound();
        $this->getJson("/api/v1/products/{$product->id}/reviews")->assertNotFound();
    }

    public function test_reviews_endpoint_paginates(): void
    {
        $product = $this->makeProduct();
        $this->makeReview($product, User::factory()->create(), 4);

        $this->getJson("/api/v1/products/{$product->id}/reviews?per_page=10")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonCount(1, 'data');
    }
}
