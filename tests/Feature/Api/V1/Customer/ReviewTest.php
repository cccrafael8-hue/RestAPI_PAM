<?php

namespace Tests\Feature\Api\V1\Customer;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use RefreshDatabase;

    private function makeOrderItem(User $owner, string $status): OrderItem
    {
        $product = Product::create([
            'name' => 'Minyak Goreng 2L',
            'price' => 42000,
            'stock' => 20,
            'weight_grams' => 2000,
            'is_active' => true,
        ]);

        $order = Order::create([
            'order_number' => 'NM-'.uniqid(),
            'user_id' => $owner->id,
            'status' => $status,
            'subtotal' => 42000,
            'total' => 42000,
        ]);

        return OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'price' => 42000,
            'quantity' => 1,
            'subtotal' => 42000,
        ]);
    }

    public function test_customer_can_review_completed_order_item(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $item = $this->makeOrderItem($customer, Order::STATUS_SELESAI);

        $this->actingAs($customer, 'sanctum')
            ->postJson("/api/v1/order-items/{$item->id}/review", [
                'rating' => 5,
                'comment' => 'Pengiriman cepat, barang bagus.',
            ])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.rating', 5)
            ->assertJsonPath('data.rating_count', 1);

        $this->actingAs($customer, 'sanctum')
            ->getJson("/api/v1/order-items/{$item->id}/review")
            ->assertOk()
            ->assertJsonPath('data.rating', 5);
    }

    public function test_review_rejected_when_order_not_completed(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $item = $this->makeOrderItem($customer, Order::STATUS_DIKIRIM);

        $this->actingAs($customer, 'sanctum')
            ->postJson("/api/v1/order-items/{$item->id}/review", ['rating' => 4])
            ->assertUnprocessable();
    }

    public function test_duplicate_review_returns_409(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $item = $this->makeOrderItem($customer, Order::STATUS_SELESAI);

        $this->actingAs($customer, 'sanctum')
            ->postJson("/api/v1/order-items/{$item->id}/review", ['rating' => 5])
            ->assertCreated();

        $this->actingAs($customer, 'sanctum')
            ->postJson("/api/v1/order-items/{$item->id}/review", ['rating' => 4])
            ->assertStatus(409);
    }

    public function test_other_customer_cannot_review_or_view(): void
    {
        $owner = User::factory()->create(['role' => 'customer']);
        $other = User::factory()->create(['role' => 'customer']);
        $item = $this->makeOrderItem($owner, Order::STATUS_SELESAI);

        $this->actingAs($other, 'sanctum')
            ->postJson("/api/v1/order-items/{$item->id}/review", ['rating' => 5])
            ->assertForbidden();

        $this->actingAs($other, 'sanctum')
            ->getJson("/api/v1/order-items/{$item->id}/review")
            ->assertForbidden();
    }

    public function test_rating_must_be_between_1_and_5(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $item = $this->makeOrderItem($customer, Order::STATUS_SELESAI);

        $this->actingAs($customer, 'sanctum')
            ->postJson("/api/v1/order-items/{$item->id}/review", ['rating' => 6])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('rating');
    }
}
