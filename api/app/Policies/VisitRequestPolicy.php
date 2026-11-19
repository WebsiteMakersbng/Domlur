<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VisitRequest;

class VisitRequestPolicy
{
    public function view(User $user, VisitRequest $visitRequest): bool
    {
        if ($user->id === $visitRequest->user_id || $user->isAdmin()) {
            return true;
        }

        return $visitRequest->listing?->owner_id === $user->id;
    }

    public function cancel(User $user, VisitRequest $visitRequest): bool
    {
        return $this->view($user, $visitRequest);
    }

    /** Scheduling/completing a visit — the listing's owner, or staff, only. */
    public function updateStatus(User $user, VisitRequest $visitRequest): bool
    {
        return $visitRequest->listing?->owner_id === $user->id || $user->isAdmin();
    }
}
