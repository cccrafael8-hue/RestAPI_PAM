<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * F15 - Data Invoice untuk pemilik pesanan.
 *
 * Aplikasi Flutter yang menggambar PDF-nya; endpoint ini menyediakan
 * datanya. Invoice hanya tersedia setelah pembayaran disetujui.
 */
class InvoiceController extends Controller
{
    public function show(Request $request, Order $order): JsonResponse
    {
        abort_unless($order->user_id === $request->user()->id, 403, 'Ini bukan pesananmu');

        $latestPayment = $order->payments()->latest('id')->first();
        $paymentApproved = $latestPayment?->status === Payment::STATUS_APPROVED;
        $orderPaid = in_array($order->status, [
            Order::STATUS_DIPROSES,
            Order::STATUS_DIKIRIM,
            Order::STATUS_SELESAI,
        ], true);

        if (! $paymentApproved && ! $orderPaid) {
            return response()->json([
                'success' => false,
                'message' => 'Invoice tersedia setelah pembayaran disetujui.',
            ], 422);
        }

        $order->load(['user', 'items']);
        $date = $latestPayment?->verified_at ?? $order->created_at;

        return response()->json([
            'success' => true,
            'data' => [
                'invoice_number' => 'INV/'.$date->format('Ymd').'/'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT),
                'date' => $date->toIso8601String(),
                'order_number' => $order->order_number,
                'order_status' => $order->status,
                'payment_status' => ($paymentApproved || $orderPaid) ? 'LUNAS' : 'BELUM LUNAS',
                'customer' => [
                    'name' => $order->user?->name,
                    'email' => $order->user?->email,
                    'phone' => $order->user?->phone,
                ],
                'address' => $order->address_snapshot,
                'courier' => $order->courier,
                'items' => $order->items->map(fn ($item) => [
                    'product_name' => $item->product_name,
                    'quantity' => (int) $item->quantity,
                    'price' => (int) $item->price,
                    'subtotal' => (int) $item->subtotal,
                ])->all(),
                'subtotal' => (int) $order->subtotal,
                'shipping_cost' => (int) $order->shipping_cost,
                'total' => (int) $order->total,
            ],
        ]);
    }
}
