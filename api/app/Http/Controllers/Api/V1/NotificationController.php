<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Notification;
use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $notifications = Notification::where('user_id', $user->id)
            ->orWhereNull('user_id')
            ->latest()
            ->limit(50)
            ->get();

        return ApiResponse::ok($notifications->map(fn ($n) => [
            'id' => $n->id,
            'title' => $n->title,
            'message' => $n->message,
            'type' => $n->type,
            'is_read' => (bool) $n->read_at,
            'created_at' => $n->created_at->toIso8601String(),
        ]));
    }

    public function markRead(Request $request, Notification $notification)
    {
        if ($notification->user_id && $notification->user_id !== $request->user()->id) {
            return ApiResponse::error('forbidden', 'Not your notification.', 403);
        }

        $notification->update(['read_at' => now()]);

        return ApiResponse::ok(['is_read' => true]);
    }
}
