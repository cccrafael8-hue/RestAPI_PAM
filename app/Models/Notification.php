<?php

namespace App\Models;

use App\Services\Notification\PushSender;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Notification extends Model
{
    protected $guarded = [];

    const UPDATED_AT = null;

    protected $casts = ["is_read" => "boolean"];

    // F13: setiap notifikasi baru juga dikirim sebagai push
    protected static function booted(): void
    {
        static::created(function (Notification $notification) {
            // tunggu transaksi database selesai dulu
            DB::afterCommit(function () use ($notification) {
                try {
                    PushSender::send($notification);
                } catch (\Throwable $e) {
                    report($e); // gagal push tidak boleh menggagalkan pesanan
                }
            });
        });
    }
}
