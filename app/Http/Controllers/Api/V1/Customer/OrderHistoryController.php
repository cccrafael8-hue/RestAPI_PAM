<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * F12 - Riwayat dan Lacak Pesanan (pelanggan).
 *
 * - Tab status: menunggu_pembayaran, diproses, dikirim, selesai, dibatalkan
 * - Detail pesanan beserta item, snapshot alamat, biaya, status pembayaran, dan timeline
 * - Konfirmasi "Pesanan Diterima" (khusus status dikirim -> selesai)
 * - Pembatalan pesanan oleh pelanggan (khusus status menunggu_pembayaran, stok kembali)
 */
class OrderHistoryController extends Controller
{
    /**
     * Daftar pesanan milik pelanggan dengan filter tab status dan pagination.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(Order::STATUS_LABELS))],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $userId = $request->user()->id;

        // Untuk tab "menunggu_pembayaran", sertakan juga pesanan yang baru saja ditolak
        // pembayarannya (karena status order dikembalikan ke menunggu_pembayaran).
        $query = Order::query()
            ->where('user_id', $userId)
            ->with([
                'items',
                'payments' => fn ($q) => $q->latest('id'),
            ])
            ->withCount('items');

        if (! empty($validated['status'])) {
            $status = $validated['status'];

            if ($status === Order::STATUS_MENUNGGU_PEMBAYARAN) {
                $query->whereIn('status', [
                    Order::STATUS_MENUNGGU_PEMBAYARAN,
                    Order::STATUS_MENUNGGU_VERIFIKASI,
                ]);
            } else {
                $query->where('status', $status);
            }
        }

        $paginator = $query->latest('id')->paginate($validated['per_page'] ?? 10);

        return response()->json([
            'success' => true,
            'data' => collect($paginator->items())
                ->map(fn (Order $order) => $this->orderSummary($order))
                ->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * Detail satu pesanan milik pelanggan termasuk timeline dan info pembayaran.
     */
    public function show(Request $request, Order $order): JsonResponse
    {
        $this->ensureOwner($request, $order);

        $order->load([
            'items.review',
            'statusLogs',
            'payments' => fn ($q) => $q->latest('id'),
        ]);

        return response()->json([
            'success' => true,
            'data' => $this->orderDetail($order),
        ]);
    }

    /**
     * Konfirmasi "Pesanan Diterima" (khusus status dikirim -> selesai).
     */
    public function confirmReceived(Request $request, Order $order): JsonResponse
    {
        $this->ensureOwner($request, $order);

        $updated = DB::transaction(function () use ($request, $order) {
            /** @var Order $locked */
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->status !== Order::STATUS_DIKIRIM) {
                abort(422, 'Pesanan hanya dapat dikonfirmasi diterima saat berstatus Dikirim.');
            }

            $locked->status = Order::STATUS_SELESAI;
            $locked->save();

            if (Schema::hasColumn('products', 'sold_count')) {
                foreach ($locked->items()->get() as $item) {
                    Product::query()
                        ->whereKey($item->product_id)
                        ->increment('sold_count', $item->quantity);
                }
            }

            $locked->statusLogs()->create([
                'status' => Order::STATUS_SELESAI,
                'note' => 'Pesanan dikonfirmasi diterima oleh pelanggan.',
                'changed_by' => $request->user()->id,
            ]);

            return $locked;
        });

        $updated->load([
            'items.review',
            'statusLogs',
            'payments' => fn ($q) => $q->latest('id'),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pesanan telah dikonfirmasi selesai.',
            'data' => $this->orderDetail($updated),
        ]);
    }

    /**
     * Batalkan pesanan oleh pelanggan (khusus status menunggu_pembayaran).
     */
    public function cancel(Request $request, Order $order): JsonResponse
    {
        $this->ensureOwner($request, $order);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $reason = trim((string) ($validated['reason'] ?? 'Dibatalkan oleh pelanggan.'));
        if ($reason === '') {
            $reason = 'Dibatalkan oleh pelanggan.';
        }

        $updated = DB::transaction(function () use ($request, $order, $reason) {
            /** @var Order $locked */
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->status !== Order::STATUS_MENUNGGU_PEMBAYARAN) {
                abort(422, 'Hanya pesanan yang belum dibayar yang dapat dibatalkan.');
            }

            foreach ($locked->items()->get() as $item) {
                Product::query()
                    ->whereKey($item->product_id)
                    ->lockForUpdate()
                    ->increment('stock', $item->quantity);
            }

            $locked->status = Order::STATUS_DIBATALKAN;
            $locked->cancellation_reason = $reason;
            $locked->save();

            $locked->statusLogs()->create([
                'status' => Order::STATUS_DIBATALKAN,
                'note' => $reason,
                'changed_by' => $request->user()->id,
            ]);

            return $locked;
        });

        $updated->load([
            'items.review',
            'statusLogs',
            'payments' => fn ($q) => $q->latest('id'),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pesanan berhasil dibatalkan dan stok produk telah dikembalikan.',
            'data' => $this->orderDetail($updated),
        ]);
    }

    private function ensureOwner(Request $request, Order $order): void
    {
        abort_unless(
            (int) $order->user_id === (int) $request->user()->id,
            403,
            'Anda tidak memiliki akses ke pesanan ini.'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function orderSummary(Order $order): array
    {
        $latestPayment = $order->payments->first();
        $isRejected = $order->status === Order::STATUS_MENUNGGU_PEMBAYARAN
            && $latestPayment?->status === Payment::STATUS_REJECTED;
        $isApproved = $latestPayment?->status === Payment::STATUS_APPROVED
            || in_array($order->status, [
                Order::STATUS_DIPROSES,
                Order::STATUS_DIKIRIM,
                Order::STATUS_SELESAI,
            ], true);

        return [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'status' => $order->status,
            'status_label' => $order->statusLabel(),
            'subtotal' => (float) $order->subtotal,
            'shipping_cost' => (float) $order->shipping_cost,
            'total' => (float) $order->total,
            'courier' => $order->courier,
            'tracking_number' => $order->tracking_number,
            'items_count' => (int) ($order->items_count ?? $order->items->count()),
            'payment_status' => $latestPayment?->status,
            'payment_rejected' => $isRejected,
            'rejection_reason' => $isRejected ? $latestPayment?->rejection_reason : null,
            'payment_deadline' => $order->payment_deadline?->toIso8601String(),
            'seconds_left' => $order->payment_deadline
                ? max(0, (int) now()->diffInSeconds($order->payment_deadline, false))
                : 0,
            'can_confirm_received' => $order->status === Order::STATUS_DIKIRIM,
            'can_cancel' => $order->status === Order::STATUS_MENUNGGU_PEMBAYARAN,
            'can_upload_proof' => $order->status === Order::STATUS_MENUNGGU_PEMBAYARAN
                && (! $order->payment_deadline || ! $order->payment_deadline->isPast()),
            'can_download_invoice' => $isApproved,
            'can_review' => $order->status === Order::STATUS_SELESAI,
            'created_at' => $order->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function orderDetail(Order $order): array
    {
        return array_merge($this->orderSummary($order), [
            'cancellation_reason' => $order->cancellation_reason,
            'address_snapshot' => $order->address_snapshot,
            'items' => $order->items->map(fn ($item) => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_name' => $item->product_name,
                'price' => (float) $item->price,
                'quantity' => (int) $item->quantity,
                'subtotal' => (float) $item->subtotal,
                'has_review' => $item->relationLoaded('review') ? $item->review !== null : false,
            ])->all(),
            'status_logs' => $order->statusLogs->map(fn ($log) => [
                'id' => $log->id,
                'status' => $log->status,
                'status_label' => Order::STATUS_LABELS[$log->status] ?? $log->status,
                'note' => $log->note,
                'created_at' => $log->created_at?->toIso8601String(),
            ])->all(),
        ]);
    }
}
