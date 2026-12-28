<?php

namespace App\Http\Controllers\Api\V1\Shared;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        return $this->mine($request)->latest('id')->limit(50)->get()->map(fn ($n) => [
            'id' => $n->id,
            'title' => $n->title,
            'body' => $n->body,
            'read_at' => $n->is_read ? $n->created_at : null,
        ]);
    }

    public function read(Request $request)
    {
        $this->mine($request)->where('is_read', false)->update(['is_read' => true]);

        return ['message' => 'Semua ditandai dibaca'];
    }

    // Hanya notifikasi milik pengguna yang sedang login
    private function mine(Request $request)
    {
        return Notification::where('user_id', $request->user()->id);
    }
}
