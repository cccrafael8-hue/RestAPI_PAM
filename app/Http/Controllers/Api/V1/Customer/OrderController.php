<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    private const SHIPPING = 18000;

    public function latest(Request $request)
    {
        $order = Order::where('user_id', $request->user()->id)->latest('id')->first();

        return ['order' => $order ? $this->show($this->expire($order)) : null];
    }

    /**
     * F08 - Validasi stok dan harga terbaru item keranjang lokal (SQLite) sebelum checkout.
     */
    public function validateCart(Request $request)
    {
        $data = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|distinct',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.price' => 'nullable|numeric|min:0',
        ]);

        $ids = collect($data['items'])->pluck('product_id')->all();
        $products = Product::query()->whereIn('id', $ids)->get()->keyBy('id');

        $valid = true;
        $subtotal = 0;
        $items = [];
        $adjustments = [];

        foreach ($data['items'] as $input) {
            $product = $products->get($input['product_id']);
            $requestedQty = (int) $input['qty'];
            $clientPrice = isset($input['price']) ? (int) $input['price'] : null;

            if (! $product || ! $product->is_active || $product->stock <= 0) {
                $valid = false;
                $adjustments[] = [
                    'product_id' => (int) $input['product_id'],
                    'type' => 'out_of_stock',
                    'message' => 'Produk tidak tersedia atau stok habis.',
                    'old_qty' => $requestedQty,
                    'new_qty' => 0,
                ];

                continue;
            }

            $latestPrice = (int) $product->price;
            $finalQty = min($requestedQty, (int) $product->stock);

            if ($requestedQty > $product->stock) {
                $valid = false;
                $adjustments[] = [
                    'product_id' => $product->id,
                    'type' => 'stock_changed',
                    'message' => "Stok {$product->name} tersisa {$product->stock}.",
                    'old_qty' => $requestedQty,
                    'new_qty' => $finalQty,
                ];
            }

            if ($clientPrice !== null && $clientPrice !== $latestPrice) {
                $valid = false;
                $adjustments[] = [
                    'product_id' => $product->id,
                    'type' => 'price_changed',
                    'message' => "Harga {$product->name} berubah menjadi Rp ".number_format($latestPrice, 0, ',', '.').'.',
                    'old_price' => $clientPrice,
                    'new_price' => $latestPrice,
                ];
            }

            $lineSubtotal = $latestPrice * $finalQty;
            $subtotal += $lineSubtotal;

            $items[] = [
                'product_id' => $product->id,
                'name' => $product->name,
                'price' => $latestPrice,
                'stock' => (int) $product->stock,
                'qty' => $finalQty,
                'subtotal' => $lineSubtotal,
            ];
        }

        return response()->json([
            'success' => true,
            'valid' => $valid,
            'subtotal' => $subtotal,
            'shipping_cost' => self::SHIPPING,
            'total' => $subtotal + self::SHIPPING,
            'items' => $items,
            'adjustments' => $adjustments,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|distinct|exists:products,id',
            'items.*.qty' => 'required|integer|min:1',
            'address_id' => 'nullable|integer|exists:addresses,id',
            'courier' => 'nullable|string|max:100',
        ]);
        $user = $request->user();

        $addressSnapshot = $this->resolveAddressSnapshot($user, $data['address_id'] ?? null);
        $courier = $data['courier'] ?? 'JNE';

        $order = DB::transaction(function () use ($data, $user, $addressSnapshot, $courier) {
            $lines = [];
            $subtotal = 0;
            foreach ($data['items'] as $item) {
                $product = Product::lockForUpdate()->find($item['product_id']);
                abort_if(! $product->is_active || $item['qty'] > $product->stock, 422, "Stok {$product->name} tidak cukup");
                $product->decrement('stock', $item['qty']);
                $price = (int) $product->price;
                $lines[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'quantity' => $item['qty'],
                    'price' => $price,
                    'subtotal' => $price * $item['qty'],
                ];
                $subtotal += $price * $item['qty'];
            }

            $order = Order::create([
                'user_id' => $user->id,
                'order_number' => 'ORD-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
                'address_snapshot' => $addressSnapshot,
                'courier' => $courier,
                'subtotal' => $subtotal,
                'shipping_cost' => self::SHIPPING,
                'total' => $subtotal + self::SHIPPING,
                'status' => Order::STATUS_MENUNGGU_PEMBAYARAN,
                'payment_deadline' => now()->addHours(24),
            ]);
            foreach ($lines as $line) {
                $order->items()->create($line);
            }
            $this->log($order, 'Pesanan dibuat');
            $this->notify($order, 'Pesanan Dibuat', "Bayar {$order->order_number} dalam 24 jam.");
            $this->notifyAdmins($order, 'Pesanan Baru Masuk', "{$order->order_number} dari {$user->name} menunggu pembayaran.");

            return $order;
        });

        return response()->json($this->show($order), 201);
    }

    public function proof(Request $request, Order $order)
    {
        abort_unless($order->user_id === $request->user()->id, 403, 'Ini bukan pesananmu');
        $this->expire($order);
        abort_unless($order->status === Order::STATUS_MENUNGGU_PEMBAYARAN, 422, 'Bukti tidak bisa dikirim untuk pesanan ini');

        $data = $request->validate([
            'bank' => 'required|string|max:100',
            'sender' => 'required|string|max:150',
            'proof' => 'required|image|mimes:jpg,jpeg,png|max:2048',
        ]);

        $order->payments()->create([
            'payment_method' => 'manual_transfer',
            'bank_name' => $data['bank'],
            'sender_name' => $data['sender'],
            'amount' => $order->total,
            'proof_image' => $request->file('proof')->store('proofs', 'public'),
            'status' => 'pending',
        ]);
        $order->update(['status' => Order::STATUS_MENUNGGU_VERIFIKASI]);
        $this->log($order, 'Bukti pembayaran dikirim');
        $this->notify($order, 'Bukti Pembayaran Terkirim', "{$order->order_number} menunggu verifikasi Admin.");
        $this->notifyAdmins($order, 'Bukti Pembayaran Masuk', "{$order->order_number} menunggu verifikasi pembayaran.");

        return $this->show($order);
    }

    // Simulasi tombol Admin. Pindahkan ke controller Admin saat F10 dikerjakan.
    // Pemilik pesanan hanya boleh memakainya di laptop (APP_ENV=local).
    public function verify(Request $request, Order $order)
    {
        $simulation = app()->environment('local', 'testing') && $order->user_id === $request->user()->id;
        abort_unless($simulation || $request->user()->isAdmin(), 403, 'Hanya Admin yang boleh memverifikasi');
        abort_unless($order->status === Order::STATUS_MENUNGGU_VERIFIKASI, 422, 'Belum ada bukti untuk dicek');
        $data = $request->validate([
            'approve' => 'required|boolean',
            'reason' => 'required_if:approve,false|nullable|string|max:200',
        ]);
        $payment = $order->payments()->latest('id')->first();

        if ($data['approve']) {
            $payment->update(['status' => 'approved', 'verified_at' => now()]);
            $order->update(['status' => Order::STATUS_DIPROSES]);
            $this->log($order, 'Pembayaran disetujui');
            $this->notify($order, 'Pembayaran Disetujui', "{$order->order_number} sedang diproses.");
        } else {
            $payment->update(['status' => 'rejected', 'rejection_reason' => $data['reason'], 'verified_at' => now()]);
            $order->update(['status' => Order::STATUS_MENUNGGU_PEMBAYARAN]);
            $this->log($order, 'Bukti pembayaran ditolak');
            $this->notify($order, 'Bukti Transfer Ditolak', $data['reason']);
        }

        return $this->show($order);
    }

    // Lewat batas waktu: batalkan dan kembalikan stok
    private function expire(Order $order): Order
    {
        if ($order->status === Order::STATUS_MENUNGGU_PEMBAYARAN && $order->payment_deadline->isPast()) {
            DB::transaction(function () use ($order) {
                foreach ($order->items as $item) {
                    Product::whereKey($item->product_id)->increment('stock', $item->quantity);
                }
                $order->update([
                    'status' => Order::STATUS_DIBATALKAN,
                    'cancellation_reason' => 'Batas waktu pembayaran habis',
                ]);
                $this->log($order, 'Dibatalkan otomatis');
            });
        }

        return $order;
    }

    // Ubah status database menjadi tulisan yang tampil di aplikasi
    private function show(Order $order): array
    {
        $payment = $order->payments()->latest('id')->first();
        $rejected = $order->status === Order::STATUS_MENUNGGU_PEMBAYARAN && $payment?->status === 'rejected';

        return [
            'id' => $order->id,
            'number' => $order->order_number,
            'total' => (int) $order->total,
            'status' => $rejected ? 'Ditolak' : match ($order->status) {
                Order::STATUS_MENUNGGU_PEMBAYARAN => 'Menunggu Pembayaran',
                Order::STATUS_MENUNGGU_VERIFIKASI => 'Menunggu Verifikasi',
                Order::STATUS_DIPROSES => 'Disetujui',
                Order::STATUS_DIKIRIM => 'Dikirim',
                Order::STATUS_SELESAI => 'Selesai',
                default => 'Dibatalkan',
            },
            'seconds_left' => max(0, (int) now()->diffInSeconds($order->payment_deadline, false)),
            'reject_reason' => $rejected ? $payment->rejection_reason : null,
        ];
    }

    private function log(Order $order, string $description): void
    {
        $order->statusLogs()->create([
            'status' => $order->status,
            'note' => $description,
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

    private function notifyAdmins(Order $order, string $title, string $body): void
    {
        $adminIds = User::query()
            ->where(function ($query) {
                $query->where('role', 'admin')
                    ->orWhere('role_id', 1);
            })
            ->pluck('id');

        foreach ($adminIds as $adminId) {
            Notification::create([
                'user_id' => $adminId,
                'title' => $title,
                'body' => $body,
                'type' => 'payment_verification',
                'reference_id' => $order->id,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveAddressSnapshot(User $user, ?int $addressId): array
    {
        $query = Address::query()->where('user_id', $user->id);

        if ($addressId !== null) {
            $address = (clone $query)->find($addressId);
            abort_unless($address !== null, 403, 'Alamat yang dipilih bukan milik akun Anda.');
        } else {
            $address = (clone $query)->orderByDesc('is_default')->latest('id')->first();
        }

        if ($address) {
            return [
                'recipient' => $address->recipient_name,
                'phone' => $address->phone,
                'address' => $address->address,
                'province' => $address->province,
                'city' => $address->city,
                'district' => $address->district,
                'postal_code' => $address->postal_code,
                'latitude' => $address->latitude !== null ? (float) $address->latitude : null,
                'longitude' => $address->longitude !== null ? (float) $address->longitude : null,
            ];
        }

        return [
            'recipient' => $user->name,
            'phone' => $user->phone ?? '081200000000',
            'address' => 'Alamat contoh, Laguboti',
        ];
    }
}
