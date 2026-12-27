<?php

namespace Tests\Feature\Api\V1\Admin;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderStatusTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $customer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->customer = User::factory()->create(['role' => 'customer']);
        $this->product = Product::create([
            'name' => 'Gula Pasir 1kg',
            'price' => 18000,
            'stock' => 5,
            'weight_grams' => 1000,
            'is_active' => true,
        ]);
    }

    private function makeOrder(string $status, int $quantity = 2): Order
    {
        $order = Order::create([
            'order_number' => 'NM-'.uniqid(),
            'user_id' => $this->customer->id,
            'status' => $status,
            'subtotal' => 18000 * $quantity,
            'total' => 18000 * $quantity,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'price' => 18000,
            'quantity' => $quantity,
            'subtotal' => 18000 * $quantity,
        ]);

        return $order;
    }

    public function test_admin_can_list_and_filter_orders(): void
    {
        $this->makeOrder(Order::STATUS_DIPROSES);
        $this->makeOrder(Order::STATUS_SELESAI);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/admin/orders?status=diproses')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.status_label', 'Diproses')
            ->assertJsonPath('data.0.items_count', 1);
    }

    public function test_customer_cannot_access_admin_orders(): void
    {
        $this->actingAs($this->customer, 'sanctum')
            ->getJson('/api/v1/admin/orders')
            ->assertForbidden();
    }

    public function test_admin_can_ship_order_with_tracking_number(): void
    {
        $order = $this->makeOrder(Order::STATUS_DIPROSES);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/admin/orders/{$order->id}/status", [
                'status' => Order::STATUS_DIKIRIM,
                'tracking_number' => 'JNE123456789',
                'courier' => 'JNE',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', Order::STATUS_DIKIRIM)
            ->assertJsonPath('data.tracking_number', 'JNE123456789')
            ->assertJsonCount(1, 'data.status_logs');
    }

    public function test_shipping_without_tracking_number_is_rejected(): void
    {
        $order = $this->makeOrder(Order::STATUS_DIPROSES);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/admin/orders/{$order->id}/status", [
                'status' => Order::STATUS_DIKIRIM,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('tracking_number');
    }

    public function test_cancelling_restores_stock_and_records_reason(): void
    {
        $order = $this->makeOrder(Order::STATUS_DIPROSES, quantity: 2);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/admin/orders/{$order->id}/status", [
                'status' => Order::STATUS_DIBATALKAN,
                'cancellation_reason' => 'Stok rusak saat pengemasan.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', Order::STATUS_DIBATALKAN);

        $this->assertSame(7, $this->product->fresh()->stock);
        $this->assertDatabaseHas('order_status_logs', [
            'order_id' => $order->id,
            'status' => Order::STATUS_DIBATALKAN,
            'changed_by' => $this->admin->id,
        ]);
    }

    public function test_cancelling_without_reason_is_rejected(): void
    {
        $order = $this->makeOrder(Order::STATUS_MENUNGGU_PEMBAYARAN);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/admin/orders/{$order->id}/status", [
                'status' => Order::STATUS_DIBATALKAN,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cancellation_reason');
    }

    public function test_illegal_transition_is_rejected(): void
    {
        $order = $this->makeOrder(Order::STATUS_DIPROSES);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/admin/orders/{$order->id}/status", [
                'status' => Order::STATUS_SELESAI,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_admin_can_complete_shipped_order(): void
    {
        $order = $this->makeOrder(Order::STATUS_DIKIRIM);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/admin/orders/{$order->id}/status", [
                'status' => Order::STATUS_SELESAI,
            ])
            ->assertOk()
            ->assertJsonPath('data.status_label', 'Selesai');
    }
}
