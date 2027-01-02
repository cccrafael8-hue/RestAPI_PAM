<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * F11 - Kelola Status Pesanan (admin).
 *
 * Aturan transisi PRD:
 * - menunggu_pembayaran -> dibatalkan (alasan wajib, stok dikembalikan)
 * - diproses -> dikirim (nomor resi wajib)
 * - diproses -> dibatalkan (alasan wajib, stok dikembalikan)
 * - dikirim -> selesai
 * Status selesai dan dibatalkan bersifat final.
 */
class OrderStatusController extends Controller
{
    /** @var array<string, array<int, string>> */
    private const ALLOWED_TRANSITIONS = [
        Order::STATUS_MENUNGGU_PEMBAYARAN => [Order::STATUS_DIBATALKAN],
        Order::STATUS_DIPROSES => [Order::STATUS_DIKIRIM, Order::STATUS_DIBATALKAN],
        Order::STATUS_DIKIRIM => [Order::STATUS_SELESAI],
    ];

    /**
     * Daftar pesanan untuk admin, dengan filter status dan pencarian.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(Order::STATUS_LABELS))],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $paginator = Order::query()
            ->with('user:id,name,email')
            ->withCount('items')
            ->when($validated['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($validated['search'] ?? null, function ($query, $search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('order_number', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($userQuery) => $userQuery->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate($validated['per_page'] ?? 15);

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
     * Detail pesanan untuk admin, termasuk item dan linimasa status.
     */
    public function show(Order $order): JsonResponse
    {
        $order->load(['user:id,name,email', 'items', 'statusLogs']);

        return response()->json([
            'success' => true,
            'data' => $this->orderDetail($order),
        ]);
    }

    /**
     * Ubah status pesanan sesuai aturan transisi PRD.
     */
    public function updateStatus(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(array_keys(Order::STATUS_LABELS))],
            'tracking_number' => ['nullable', 'string', 'max:100'],
            'courier' => ['nullable', 'string', 'max:100'],
            'cancellation_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $target = $validated['status'];

        $updated = DB::transaction(function () use ($request, $order, $validated, $target) {
            /** @var Order $locked */
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            $allowed = self::ALLOWED_TRANSITIONS[$locked->status] ?? [];

            if (! in_array($target, $allowed, true)) {
                throw ValidationException::withMessages([
                    'status' => "Status pesanan tidak dapat diubah dari {$locked->statusLabel()} ke ".
                        (Order::STATUS_LABELS[$target] ?? $target).'.',
                ]);
            }

            if ($target === Order::STATUS_DIKIRIM && blank($validated['tracking_number'] ?? null)) {
                throw ValidationException::withMessages([
                    'tracking_number' => 'Nomor resi wajib diisi saat pesanan dikirim.',
                ]);
            }

            if ($target === Order::STATUS_DIBATALKAN && blank($validated['cancellation_reason'] ?? null)) {
                throw ValidationException::withMessages([
                    'cancellation_reason' => 'Alasan pembatalan wajib diisi.',
                ]);
            }

            if ($target === Order::STATUS_DIBATALKAN) {
                $this->restoreStock($locked);
                $locked->cancellation_reason = $validated['cancellation_reason'];
            }

            if ($target === Order::STATUS_SELESAI && Schema::hasColumn('products', 'sold_count')) {
                foreach ($locked->items()->get() as $item) {
                    Product::query()
                        ->whereKey($item->product_id)
                        ->increment('sold_count', $item->quantity);
                }
            }

            if ($target === Order::STATUS_DIKIRIM) {
                $locked->tracking_number = $validated['tracking_number'];
                if (filled($validated['courier'] ?? null)) {
                    $locked->courier = $validated['courier'];
                }
            }

            $locked->status = $target;
            $locked->save();

            $locked->statusLogs()->create([
                'status' => $target,
                'note' => $target === Order::STATUS_DIBATALKAN
                    ? $validated['cancellation_reason']
                    : ($validated['tracking_number'] ?? null),
                'changed_by' => $request->user()->id,
            ]);

            $this->notifyStatusChanged($locked, $target, $validated);

            return $locked;
        });

        $updated->load(['user:id,name,email', 'items', 'statusLogs']);

        return response()->json([
            'success' => true,
            'message' => 'Status pesanan berhasil diperbarui.',
            'data' => $this->orderDetail($updated),
        ]);
    }

    /**
     * Kembalikan stok semua item pesanan yang dibatalkan.
     */
    private function restoreStock(Order $order): void
    {
        foreach ($order->items()->get() as $item) {
            Product::query()
                ->whereKey($item->product_id)
                ->lockForUpdate()
                ->increment('stock', $item->quantity);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function orderSummary(Order $order): array
    {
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
            'items_count' => (int) ($order->items_count ?? $order->items()->count()),
            'created_at' => $order->created_at?->toIso8601String(),
            'user' => [
                'id' => $order->user?->id,
                'name' => $order->user?->name,
                'email' => $order->user?->email,
            ],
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
            'payment_deadline' => $order->payment_deadline?->toIso8601String(),
            'items' => $order->items->map(fn ($item) => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_name' => $item->product_name,
                'price' => (float) $item->price,
                'quantity' => (int) $item->quantity,
                'subtotal' => (float) $item->subtotal,
            ])->all(),
            'status_logs' => $order->statusLogs->map(fn ($log) => [
                'id' => $log->id,
                'status' => $log->status,
                'status_label' => Order::STATUS_LABELS[$log->status] ?? $log->status,
                'note' => $log->note,
                'changed_by' => $log->changed_by,
                'created_at' => $log->created_at?->toIso8601String(),
            ])->all(),
        ]);
    }

    /**
     * F11 / F13 - Kirim notifikasi ke pelanggan setiap status pesanan berubah.
     *
     * @param  array<string, mixed>  $validated
     */
    private function notifyStatusChanged(Order $order, string $target, array $validated): void
    {
        [$title, $body] = match ($target) {
            Order::STATUS_DIKIRIM => [
                'Pesanan Dikirim',
                "{$order->order_number} telah dikirim".
                    ($order->courier ? " via {$order->courier}" : '').
                    ($order->tracking_number ? " (Resi: {$order->tracking_number})." : '.'),
            ],
            Order::STATUS_SELESAI => [
                'Pesanan Selesai',
                "{$order->order_number} telah selesai. Anda dapat memberi ulasan dan mengunduh invoice.",
            ],
            Order::STATUS_DIBATALKAN => [
                'Pesanan Dibatalkan',
                "{$order->order_number} dibatalkan: ".($validated['cancellation_reason'] ?? 'Dibatalkan oleh Admin.'),
            ],
            default => [
                'Status Pesanan Diperbarui',
                "{$order->order_number} kini berstatus {$order->statusLabel()}.",
            ],
        };

        Notification::create([
            'user_id' => $order->user_id,
            'title' => $title,
            'body' => $body,
            'type' => 'order',
            'reference_id' => $order->id,
        ]);
    }
}
