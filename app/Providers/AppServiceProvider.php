<?php

namespace App\Providers;

use App\Models\Notification;
use App\Models\Order;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // F13: beri tahu pembeli saat pesanannya dikirim, selesai, atau dibatalkan
        Order::updated(function (Order $order) {
            $titles = [
                Order::STATUS_DIKIRIM => 'Pesanan Dikirim',
                Order::STATUS_SELESAI => 'Pesanan Selesai',
                Order::STATUS_DIBATALKAN => 'Pesanan Dibatalkan',
            ];

            if ($order->wasChanged('status') && isset($titles[$order->status])) {
                Notification::create([
                    'user_id' => $order->user_id,
                    'title' => $titles[$order->status],
                    'body' => $order->cancellation_reason ?? $order->order_number,
                    'type' => 'order',
                    'reference_id' => $order->id,
                ]);
            }
        });
    }
}
