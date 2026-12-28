<?php

namespace App\Console\Commands;

use App\Models\DeviceToken;
use App\Models\Notification;
use App\Models\User;
use App\Services\Notification\PushSender;
use Illuminate\Console\Command;

/**
 * Untuk uji coba dan demo F13:
 *   php artisan notif:tes email@contoh.com
 */
class KirimNotifTes extends Command
{
    protected $signature = 'notif:tes {email} {--tunda=10 : detik menunggu sebelum dikirim}';

    protected $description = 'Kirim push notification percobaan ke seorang pengguna';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('Email itu tidak ada di database.');

            return self::FAILURE;
        }

        $devices = DeviceToken::where('user_id', $user->id)->count();

        if ($devices === 0) {
            $this->error('Belum ada perangkat. Masuk dulu di aplikasi sebagai pembeli.');

            return self::FAILURE;
        }

        $this->info("Dikirim {$this->option('tunda')} detik lagi. Kunci layar HP sekarang.");
        sleep((int) $this->option('tunda'));

        // withoutEvents: supaya dikirim sekali saja, di bawah ini, dan errornya terlihat
        $notification = Notification::withoutEvents(fn () => Notification::create([
            'user_id' => $user->id,
            'title' => 'Pesanan Dikirim',
            'body' => 'Percobaan push notification NusaMart.',
            'type' => 'order',
        ]));

        $sent = PushSender::send($notification);
        $this->info("Terkirim ke {$sent} dari {$devices} perangkat.");

        return $sent > 0 ? self::SUCCESS : self::FAILURE;
    }
}
