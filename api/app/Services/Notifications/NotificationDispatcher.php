<?php

namespace App\Services\Notifications;

use App\Models\Notification;
use App\Models\User;

/** A plain injectable service, not an event listener — explicit call sites, matching AuditLogger's style. */
class NotificationDispatcher
{
    public function notify(User $user, string $type, string $title, string $message): ?Notification
    {
        $preferences = $user->notification_preferences ?? [];
        if (($preferences[$type] ?? true) === false) {
            return null;
        }

        return Notification::create([
            'user_id' => $user->id,
            'type' => $type,
            'title' => $title,
            'message' => $message,
        ]);
    }
}
