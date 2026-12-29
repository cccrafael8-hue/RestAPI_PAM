<?php

namespace Tests\Feature\Api\V1\Admin;

use App\Models\Notification;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): array
    {
        $admin = User::factory()->create(['role' => 'admin']);

        return [$admin, $admin->createToken('flutter')->plainTextToken];
    }

    private function pendingPayment(array $paymentAttributes = [], array $orderAttributes = []): array
    {
        $customer = User::factory()->create([
            'role' => 'customer',
            'phone' => '081234567890',
        ]);
        $order = Order::create(array_merge([
            'order_number' => 'ORD-'.uniqid(),
            'user_id' => $customer->id,
            'status' => Order::STATUS_MENUNGGU_VERIFIKASI,
            'subtotal' => 75000,
            'shipping_cost' => 18000,
            'total' => 93000,
            'courier' => 'JNE',
            'address_snapshot' => [
                'recipient' => $customer->name,
                'phone' => '081234567890',
                'address' => 'Jl. Merdeka No. 1',
            ],
        ], $orderAttributes));
        $payment = $order->payments()->create(array_merge([
            'payment_method' => 'manual_transfer',
            'bank_name' => 'BRI',
            'sender_name' => $customer->name,
            'amount' => 93000,
            'proof_image' => 'proofs/bukti.jpg',
            'status' => Payment::STATUS_PENDING,
        ], $paymentAttributes));

        return [$customer, $order, $payment];
    }

    public function test_admin_lists_pending_payments_oldest_first(): void
    {
        [, $token] = $this->admin();
        [, , $first] = $this->pendingPayment();
        [, , $second] = $this->pendingPayment();
        $this->pendingPayment(['status' => Payment::STATUS_APPROVED]);

        $this->withToken($token)->getJson('/api/v1/admin/payments')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('data.1.id', $second->id)
            ->assertJsonPath('data.0.amount', 93000)
            ->assertJsonPath('data.0.order.status', Order::STATUS_MENUNGGU_VERIFIKASI)
            ->assertJsonPath('meta.total', 2);

        $proofUrl = $this->withToken($token)->getJson('/api/v1/admin/payments')
            ->json('data.0.proof_url');
        $this->assertStringStartsWith('http', $proofUrl);
    }

    public function test_customer_cannot_access_payment_verification(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $token = $customer->createToken('flutter')->plainTextToken;
        [, , $payment] = $this->pendingPayment();

        $this->withToken($token)->getJson('/api/v1/admin/payments')->assertForbidden();
        $this->withToken($token)->postJson("/api/v1/admin/payments/{$payment->id}/approve")
            ->assertForbidden();
    }

    public function test_admin_approves_payment(): void
    {
        [$admin, $token] = $this->admin();
        [$customer, $order, $payment] = $this->pendingPayment();

        $this->withToken($token)->postJson("/api/v1/admin/payments/{$payment->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', Payment::STATUS_APPROVED)
            ->assertJsonPath('data.verified_by.id', $admin->id)
            ->assertJsonPath('data.order.status', Order::STATUS_DIPROSES);

        $this->assertSame(Order::STATUS_DIPROSES, $order->fresh()->status);
        $this->assertNotNull($payment->fresh()->verified_at);
        $this->assertDatabaseHas('order_status_logs', [
            'order_id' => $order->id,
            'status' => Order::STATUS_DIPROSES,
            'changed_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $customer->id,
            'title' => 'Pembayaran Disetujui',
            'reference_id' => $order->id,
        ]);
    }

    public function test_admin_rejects_payment_with_reason(): void
    {
        [$admin, $token] = $this->admin();
        [$customer, $order, $payment] = $this->pendingPayment();

        $this->withToken($token)->postJson("/api/v1/admin/payments/{$payment->id}/reject", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $this->withToken($token)->postJson("/api/v1/admin/payments/{$payment->id}/reject", [
            'reason' => 'Nominal tidak sesuai.',
        ])->assertOk()
            ->assertJsonPath('data.status', Payment::STATUS_REJECTED)
            ->assertJsonPath('data.rejection_reason', 'Nominal tidak sesuai.')
            ->assertJsonPath('data.verified_by.id', $admin->id)
            ->assertJsonPath('data.order.status', Order::STATUS_MENUNGGU_PEMBAYARAN);

        $this->assertSame(Order::STATUS_MENUNGGU_PEMBAYARAN, $order->fresh()->status);
        $this->assertDatabaseHas('order_status_logs', [
            'order_id' => $order->id,
            'status' => Order::STATUS_MENUNGGU_PEMBAYARAN,
            'changed_by' => $admin->id,
        ]);
        $this->assertSame(1, Notification::where('user_id', $customer->id)
            ->where('title', 'Bukti Transfer Ditolak')->count());
    }

    public function test_verified_payment_cannot_be_verified_again(): void
    {
        [, $token] = $this->admin();
        [, , $payment] = $this->pendingPayment();

        $this->withToken($token)->postJson("/api/v1/admin/payments/{$payment->id}/approve")
            ->assertOk();
        $this->withToken($token)->postJson("/api/v1/admin/payments/{$payment->id}/approve")
            ->assertUnprocessable();
        $this->withToken($token)->postJson("/api/v1/admin/payments/{$payment->id}/reject", [
            'reason' => 'Terlambat.',
        ])->assertUnprocessable();
    }
}
