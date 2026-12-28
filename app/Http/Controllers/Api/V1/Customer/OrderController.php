<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Product;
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

    public function store(Request $request)
    {
        $data = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|distinct|exists:products,id',
            'items.*.qty' => 'required|integer|min:1',
        ]);
        $user = $request->user();

        $order = DB::transaction(function () use ($data, $user) {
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

            // Alamat contoh. Alamat asli diisi di Checkout (F08).
            $order = Order::create([
                'user_id' => $user->id,
                'order_number' => 'ORD-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
                'address_snapshot' => [
                    'recipient' => $user->name,
                    'phone' => '081200000000',
                    'address' => 'Alamat contoh, Laguboti',
                ],
                'courier' => 'JNE',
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
            'proof_image' => $request->file('proof')->store('proofs'),
            'status' => 'pending',
        ]);
        $order->update(['status' => Order::STATUS_MENUNGGU_VERIFIKASI]);
        $this->log($order, 'Bukti pembayaran dikirim');
        $this->notify($order, 'Bukti Pembayaran Terkirim', "{$order->order_number} menunggu verifikasi Admin.");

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
}
