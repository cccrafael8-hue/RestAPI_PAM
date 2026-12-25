<?php

namespace App\Http\Controllers\Api\V1\Shared;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\User;

class NotificationController extends Controller
{
    public function index()
    {
        return $this->mine()->latest('id')->limit(50)->get()->map(fn ($n) => [
            'id' => $n->id,
            'title' => $n->title,
            'body' => $n->body,
            'read_at' => $n->is_read ? $n->created_at : null,
        ]);
    }

    public function read()
    {
        $this->mine()->where('is_read', false)->update(['is_read' => true]);

        return ['message' => 'Semua ditandai dibaca'];
    }

    // Sementara belum ada login (F01): pakai akun demo
    private function mine()
    {
        $id = User::where('email', 'demo@nusamart.test')->value('id');

        return Notification::where('user_id', $id);
    }
}
