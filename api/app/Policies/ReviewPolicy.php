<?php

namespace App\Policies;

use App\Models\Review;
use App\Models\User;

class ReviewPolicy
{
    /**
     * Approving/rejecting is scoped to the PM the review is actually about — a review of one of
     * their listings, of them personally as a property manager, or of a technician they created.
     * It's their own business relationship being reviewed, not a platform-wide admin decision —
     * admin keeps read-only visibility into the queue (Admin\ReviewModerationController::index()),
     * the same "view yes, act no" split already used for admin's conversation access.
     */
    public function moderate(User $user, Review $review): bool
    {
        if (! $user->isPropertyManager()) {
            return false;
        }

        return match ($review->review_type) {
            Review::TYPE_LISTING => $review->listing?->owner_id === $user->id,
            Review::TYPE_PROPERTY_MANAGER => $review->reviewee_user_id === $user->id,
            Review::TYPE_TECHNICIAN => $review->reviewee?->technicianProfile?->created_by === $user->id,
            default => false,
        };
    }
}
