<?php

namespace App\Policies;

use App\Models\MaintenanceTicket;
use App\Models\User;

/**
 * Legacy tickets were linked by copied email strings with no auth check at
 * all. Here: the tenant who filed it, the owner of the listing it's against,
 * or staff, may view/update it — everyone else gets a 403.
 */
class MaintenanceTicketPolicy
{
    public function view(User $user, MaintenanceTicket $ticket): bool
    {
        if ($user->isAdmin()) {
            return true;
        }
        if ($user->id === $ticket->tenantProfile->user_id) {
            return true;
        }
        if ($user->id === $ticket->assigned_to) {
            return true;
        }

        return $ticket->listing?->owner_id === $user->id;
    }

    public function update(User $user, MaintenanceTicket $ticket): bool
    {
        return $this->view($user, $ticket);
    }

    public function assign(User $user, MaintenanceTicket $ticket): bool
    {
        return $user->isAdmin() || $ticket->listing?->owner_id === $user->id;
    }

    public function accept(User $user, MaintenanceTicket $ticket): bool
    {
        return $user->id === $ticket->assigned_to;
    }
}
