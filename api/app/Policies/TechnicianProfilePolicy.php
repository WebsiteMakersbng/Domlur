<?php

namespace App\Policies;

use App\Models\TechnicianProfile;
use App\Models\User;

/** A technician's own account never manages itself — only the PM who created it, or staff. */
class TechnicianProfilePolicy
{
    public function view(User $user, TechnicianProfile $profile): bool
    {
        return $user->id === $profile->created_by || $user->isAdmin();
    }

    public function update(User $user, TechnicianProfile $profile): bool
    {
        return $this->view($user, $profile);
    }
}
