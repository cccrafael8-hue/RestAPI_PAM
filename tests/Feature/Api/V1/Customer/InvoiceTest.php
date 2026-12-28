<?php

namespace Tests\Feature\Api\V1\Customer;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    use RefreshDatabase;

    private function makeOrder(User $user, string $status, ?string $paymentStatus = null): Order
    {
        $product = Product::create([
            'name' => 'Beras Premium 5kg',
            'price' => 75000,
            'stock' => 10,
            'weight_grams' => 5000,
            'is_active' => true,
        ]);
        $order = Order::create([
            'order_number' => 'ORD-20261228-ABC123',
            'user_id' => $user->id,
            'status' => $status,
            'subtotal' => 150000,
            'shipping_cost' => 18000,
            'total' => 168000,
            'courier' => 'JNE',
            'address_snapshot' => [
                'recipient' => $user->name,
                'phone' => '081234567890',
                'address' => 'Jl. Merdeka No. 1',
            ],
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'price' => 75000,
            'quantity' => 2,
            'subtotal' => 150000,
        ]);

        if ($paymentStatus !== null) {
            $order->payments()->create([
                'payment_method' => 'manual_transfer',
                'bank_name' => 'BRI',
                'sender_name' => $user->name,
                'amount' => 168000,
                'proof_image' => 'proofs/bukti.jpg',
                'status' => $paymentStatus,
                'verified_at' => $paymentStatus === Payment::STATUS_APPROVED ? now() : null,
            ]);
        }

        return $order;
    }

    public function test_invoice_available_after_payment_approved(): void
    {
        $user = User::factory()->create(['role' => 'customer', 'phone' => '081234567890']);
        $token = $user->createToken('flutter')->plainTextToken;
        $order = $this->makeOrder($user, Order::STATUS_DIPROSES, Payment::STATUS_APPROVED);

        $response = $this->withToken($token)->getJson("/api/v1/orders/{$order->id}/invoice")
            ->assertOk()
            ->assertJsonPath('data.order_number', 'ORD-20261228-ABC123')
            ->assertJsonPath('data.payment_status', 'LUNAS')
            ->assertJsonPath('data.customer.email', $user->email)
            ->assertJsonPath('data.customer.phone', '081234567890')
            ->assertJsonPath('data.items.0.product_name', 'Beras Premium 5kg')
            ->assertJsonPath('data.items.0.quantity', 2)
            ->assertJsonPath('data.subtotal', 150000)
            ->assertJsonPath('data.shipping_cost', 18000)
            ->assertJsonPath('data.total', 168000);

        $this->assertMatchesRegularExpression(
            '#^INV/\d{8}/\d{6}$#',
            $response->json('data.invoice_number')
        );
    }

    public function test_invoice_rejected_before_payment_approved(): void
    {
        $user = User::factory()->create(['role' => 'customer']);
        $token = $user->createToken('flutter')->plainTextToken;
        $order = $this->makeOrder($user, Order::STATUS_MENUNGGU_VERIFIKASI, Payment::STATUS_PENDING);

        $this->withToken($token)->getJson("/api/v1/orders/{$order->id}/invoice")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Invoice tersedia setelah pembayaran disetujui.');
    }

    public function test_invoice_only_for_order_owner(): void
    {
        $owner = User::factory()->create(['role' => 'customer']);
        $other = User::factory()->create(['role' => 'customer']);
        $order = $this->makeOrder($owner, Order::STATUS_SELESAI, Payment::STATUS_APPROVED);

        $this->withToken($other->createToken('flutter')->plainTextToken)
            ->getJson("/api/v1/orders/{$order->id}/invoice")
            ->assertForbidden();

    }

    public function test_invoice_requires_authentication(): void
    {
        $owner = User::factory()->create(['role' => 'customer']);
        $order = $this->makeOrder($owner, Order::STATUS_SELESAI, Payment::STATUS_APPROVED);

        $this->getJson("/api/v1/orders/{$order->id}/invoice")->assertUnauthorized();
    }
}
