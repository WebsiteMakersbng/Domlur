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

    /**
     * Alert every staff user who holds the given marketplace permission (e.g. a moderator for new content,
     * billing/super_admin for payments). Each recipient's per-type opt-out is still honoured.
     */
    public function notifyStaff(string $permission, string $title, string $message): int
    {
        $slugs = collect(config('permissions.roles', []))
            ->filter(fn ($perms) => in_array('*', $perms, true) || in_array($permission, $perms, true))
            ->keys()->all();

        $sent = 0;
        User::whereHas('roles', fn ($q) => $q->whereIn('slug', $slugs))->get()->each(function (User $u) use ($title, $message, &$sent) {
            $this->notify($u, 'marketplace', $title, $message) && $sent++;
        });

        return $sent;
    }
}
