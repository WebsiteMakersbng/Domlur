<?php

namespace App\Policies;

use App\Models\Listing;
use App\Models\User;

/**
 * The legacy app had zero ownership check on listing writes — anyone could
 * update or delete any listing. This is the fix: only the owner, or staff,
 * may mutate a listing; everyone may read (browsing stays public by design).
 */
class ListingPolicy
{
    /**
     * property_manager is now a real, application-approved role — posting a
     * listing requires it. Previously this ability didn't exist at all and
     * any authenticated user could post; that made the PM-approval gate
     * elsewhere in the app cosmetic.
     */
    public function create(User $user): bool
    {
        return $user->isPropertyManager() || $user->isAdmin();
    }

    /**
     * Detail visibility. Approved listings are public. Anything else (pending, rejected, expired, draft, …) is only
     * for its owner and for staff, so moderation and the owner's own preview keep working. Callers that may have no
     * signed-in viewer should use {@see self::canView()}.
     */
    public function view(?User $user, Listing $listing): bool
    {
        return self::canView($user, $listing);
    }

    public static function canView(?User $user, Listing $listing): bool
    {
        if ($listing->status === 'approved') {
            return true;
        }

        return $user !== null && ($user->id === $listing->owner_id || $user->isAdmin());
    }

    public function update(User $user, Listing $listing): bool
    {
        return $user->id === $listing->owner_id || $user->isAdmin();
    }

    public function delete(User $user, Listing $listing): bool
    {
        return $user->id === $listing->owner_id || $user->isAdmin();
    }

    public function bump(User $user, Listing $listing): bool
    {
        return $user->id === $listing->owner_id;
    }

    /** Approve/reject a pending submission — staff only. */
    public function moderate(User $user): bool
    {
        return $user->isAdmin();
    }
}
