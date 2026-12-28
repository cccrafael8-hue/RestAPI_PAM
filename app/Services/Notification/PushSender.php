<?php

namespace App\Services\Notification;

use App\Models\DeviceToken;
use App\Models\Notification;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification as FcmNotification;
use Kreait\Laravel\Firebase\Facades\Firebase;

/**
 * F13 - kirim push notification lewat Firebase Cloud Messaging.
 */
class PushSender
{
    /**
     * @return int jumlah perangkat yang berhasil dikirimi
     */
    public static function send(Notification $notification): int
    {
        $tokens = DeviceToken::where('user_id', $notification->user_id)->pluck('token')->all();

        if ($tokens === []) {
            return 0;
        }

        $message = CloudMessage::new()
            ->withNotification(FcmNotification::create($notification->title, $notification->body))
            ->withAndroidConfig(['priority' => 'high']);

        $report = Firebase::messaging()->sendMulticast($message, $tokens);

        // Buang token perangkat yang sudah tidak berlaku
        DeviceToken::whereIn('token', [...$report->unknownTokens(), ...$report->invalidTokens()])->delete();

        foreach ($report->failures()->getItems() as $failure) {
            report($failure->error());
        }

        return $report->successes()->count();
    }
}
