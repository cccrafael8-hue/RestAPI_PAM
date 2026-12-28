<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * F10 - Verifikasi Pembayaran (admin).
 *
 * Endpoint resmi untuk memeriksa bukti transfer F09. Endpoint simulasi
 * POST /orders/{order}/verify milik F09 tidak diubah.
 */
class PaymentVerificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => 'nullable|in:pending,approved,rejected',
            'per_page' => 'nullable|integer|min:1',
        ]);

        $status = $data['status'] ?? Payment::STATUS_PENDING;
        $perPage = min((int) ($data['per_page'] ?? 10), 50);

        $query = Payment::query()
            ->where('status', $status)
            ->with(['order.user', 'verifier:id,name']);

        // Antrean pending diperiksa dari yang paling lama menunggu.
        if ($status === Payment::STATUS_PENDING) {
            $query->oldest('id');
        } else {
            $query->latest('id');
        }

        $paginator = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => collect($paginator->items())
                ->map(fn (Payment $payment) => $this->paymentPayload($payment))
                ->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(Payment $payment): JsonResponse
    {
        $payment->load(['order.user', 'verifier:id,name']);

        return response()->json([
            'success' => true,
            'data' => $this->paymentPayload($payment),
        ]);
    }

    public function approve(Request $request, Payment $payment): JsonResponse
    {
        $payment = DB::transaction(function () use ($request, $payment) {
            $payment = Payment::lockForUpdate()->findOrFail($payment->id);
            $order = Order::lockForUpdate()->findOrFail($payment->order_id);

            $this->ensureVerifiable($payment, $order);

            $payment->update([
                'status' => Payment::STATUS_APPROVED,
                'rejection_reason' => null,
                'verified_by' => $request->user()->id,
                'verified_at' => now(),
            ]);
            $order->update(['status' => Order::STATUS_DIPROSES]);

            $this->log($order, 'Pembayaran disetujui', $request->user()->id);
            $this->notify($order, 'Pembayaran Disetujui', "{$order->order_number} sedang diproses.");

            return $payment;
        });

        $payment->load(['order.user', 'verifier:id,name']);

        return response()->json([
            'success' => true,
            'data' => $this->paymentPayload($payment),
        ]);
    }

    public function reject(Request $request, Payment $payment): JsonResponse
    {
        $data = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $payment = DB::transaction(function () use ($request, $payment, $data) {
            $payment = Payment::lockForUpdate()->findOrFail($payment->id);
            $order = Order::lockForUpdate()->findOrFail($payment->order_id);

            $this->ensureVerifiable($payment, $order);

            $payment->update([
                'status' => Payment::STATUS_REJECTED,
                'rejection_reason' => $data['reason'],
                'verified_by' => $request->user()->id,
                'verified_at' => now(),
            ]);
            $order->update(['status' => Order::STATUS_MENUNGGU_PEMBAYARAN]);

            $this->log($order, 'Bukti pembayaran ditolak', $request->user()->id);
            $this->notify($order, 'Bukti Transfer Ditolak', $data['reason']);

            return $payment;
        });

        $payment->load(['order.user', 'verifier:id,name']);

        return response()->json([
            'success' => true,
            'data' => $this->paymentPayload($payment),
        ]);
    }

    private function ensureVerifiable(Payment $payment, Order $order): void
    {
        abort_unless(
            $payment->status === Payment::STATUS_PENDING,
            422,
            'Pembayaran ini sudah diverifikasi.'
        );
        abort_unless(
            $order->status === Order::STATUS_MENUNGGU_VERIFIKASI,
            422,
            'Pesanan ini tidak sedang menunggu verifikasi.'
        );
    }

    private function log(Order $order, string $note, int $changedBy): void
    {
        $order->statusLogs()->create([
            'status' => $order->status,
            'note' => $note,
            'changed_by' => $changedBy,
        ]);
    }

    private function notify(Order $order, string $title, string $body): void
    {
        Notification::create([
            'user_id' => $order->user_id,
            'title' => $title,
            'body' => $body,
            'type' => 'order',
            'reference_id' => $order->id,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentPayload(Payment $payment): array
    {
        $order = $payment->order;

        return [
            'id' => $payment->id,
            'status' => $payment->status,
            'amount' => (int) $payment->amount,
            'bank_name' => $payment->bank_name,
            'sender_name' => $payment->sender_name,
            'proof_url' => $this->proofUrl($payment->proof_image),
            'rejection_reason' => $payment->rejection_reason,
            'verified_at' => $payment->verified_at?->toIso8601String(),
            'verified_by' => $payment->verifier ? [
                'id' => $payment->verifier->id,
                'name' => $payment->verifier->name,
            ] : null,
            'created_at' => $payment->created_at?->toIso8601String(),
            'order' => $order ? [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'status' => $order->status,
                'total' => (int) $order->total,
                'subtotal' => (int) $order->subtotal,
                'shipping_cost' => (int) $order->shipping_cost,
                'courier' => $order->courier,
                'address_snapshot' => $order->address_snapshot,
                'user' => $order->user ? [
                    'id' => $order->user->id,
                    'name' => $order->user->name,
                    'email' => $order->user->email,
                    'phone' => $order->user->phone,
                ] : null,
            ] : null,
        ];
    }

    private function proofUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return Storage::disk('public')->url($path);
    }
}
