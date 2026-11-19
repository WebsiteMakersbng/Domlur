<?php

namespace App\Policies;

use App\Models\Lease;
use App\Models\User;

class LeasePolicy
{
    public function view(User $user, Lease $lease): bool
    {
        if ($user->isAdmin() || $lease->listing?->owner_id === $user->id) {
            return true;
        }

        return $user->id === $lease->tenantProfile->user_id;
    }

    public function manage(User $user, Lease $lease): bool
    {
        return $lease->listing?->owner_id === $user->id || $user->isAdmin();
    }

    public function requestRenewal(User $user, Lease $lease): bool
    {
        return $user->id === $lease->tenantProfile->user_id;
    }
}
