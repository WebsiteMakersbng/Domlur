<?php

namespace App\Policies;

use App\Models\PropertyApplication;
use App\Models\User;

class PropertyApplicationPolicy
{
    public function view(User $user, PropertyApplication $application): bool
    {
        if ($user->id === $application->user_id || $user->isAdmin()) {
            return true;
        }

        return $application->listing?->owner_id === $user->id;
    }

    /** Moving the pipeline forward — the listing's owner, or staff, only. */
    public function updateStatus(User $user, PropertyApplication $application): bool
    {
        return $application->listing?->owner_id === $user->id || $user->isAdmin();
    }

    public function withdraw(User $user, PropertyApplication $application): bool
    {
        return $user->id === $application->user_id && ! $application->isTerminal();
    }
}
