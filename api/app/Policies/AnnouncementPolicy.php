<?php

namespace App\Policies;

use App\Models\Announcement;
use App\Models\User;

class AnnouncementPolicy
{
    public function create(User $user): bool
    {
        return $user->isPropertyManager() || $user->isAdmin();
    }

    public function update(User $user, Announcement $announcement): bool
    {
        return $user->id === $announcement->posted_by || $user->isAdmin();
    }

    public function delete(User $user, Announcement $announcement): bool
    {
        return $this->update($user, $announcement);
    }
}
