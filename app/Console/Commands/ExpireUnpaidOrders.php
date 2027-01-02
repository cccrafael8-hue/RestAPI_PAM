<?php

namespace App\Console\Commands;

use App\Models\Notification;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * F09 - Batalkan otomatis pesanan yang melewati batas waktu pembayaran
 * dan kembalikan stok produk.
 *
 * Pemakaian:
 *   php artisan orders:expire-unpaid
 */
class ExpireUnpaidOrders extends Command
{
    protected $signature = 'orders:expire-unpaid';

    protected $description = 'Batalkan pesanan menunggu_pembayaran yang sudah melewati payment_deadline dan kembalikan stok';

    public function handle(): int
    {
        $expiredIds = Order::query()
            ->where('status', Order::STATUS_MENUNGGU_PEMBAYARAN)
            ->whereNotNull('payment_deadline')
            ->where('payment_deadline', '<', now())
            ->pluck('id');

        $cancelled = 0;

        foreach ($expiredIds as $orderId) {
            $didCancel = DB::transaction(function () use ($orderId) {
                /** @var Order|null $order */
                $order = Order::query()->lockForUpdate()->find($orderId);

                if (
                    ! $order
                    || $order->status !== Order::STATUS_MENUNGGU_PEMBAYARAN
                    || ! $order->payment_deadline
                    || ! $order->payment_deadline->isPast()
                ) {
                    return false;
                }

                foreach ($order->items()->get() as $item) {
                    Product::query()
                        ->whereKey($item->product_id)
                        ->lockForUpdate()
                        ->increment('stock', $item->quantity);
                }

                $order->update([
                    'status' => Order::STATUS_DIBATALKAN,
                    'cancellation_reason' => 'Batas waktu pembayaran habis',
                ]);

                $order->statusLogs()->create([
                    'status' => Order::STATUS_DIBATALKAN,
                    'note' => 'Dibatalkan otomatis karena melewati batas waktu pembayaran.',
                ]);

                Notification::create([
                    'user_id' => $order->user_id,
                    'title' => 'Pesanan Dibatalkan Otomatis',
                    'body' => "{$order->order_number} dibatalkan karena melewati batas waktu pembayaran.",
                    'type' => 'order',
                    'reference_id' => $order->id,
                ]);

                return true;
            });

            if ($didCancel) {
                $cancelled++;
            }
        }

        $this->info("Selesai: {$cancelled} pesanan kedaluwarsa dibatalkan.");

        return self::SUCCESS;
    }
}
