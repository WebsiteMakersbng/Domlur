<?php

namespace App\Policies;

use App\Models\TenantProfile;
use App\Models\User;

/**
 * The legacy app's tenant/PM dashboards were keyed by an unauthenticated
 * `?email=` query param — anyone could read or write another tenant's KYC
 * docs, lease terms, and rent history just by passing their email (IDOR).
 * This closes that: only the tenant themself, or staff, may view/edit it.
 * A property owner may view (not edit) the profile of a tenant currently
 * renting one of their listings.
 */
class TenantProfilePolicy
{
    public function view(User $user, TenantProfile $profile): bool
    {
        if ($user->id === $profile->user_id || $user->isAdmin()) {
            return true;
        }

        return $user->isPropertyManager() && $profile->leases()->whereHas('listing', fn ($q) => $q->where('owner_id', $user->id))->exists();
    }

    public function update(User $user, TenantProfile $profile): bool
    {
        return $user->id === $profile->user_id || $user->isAdmin();
    }

    /**
     * Marking KYC verified/rejected — only the PM who has this tenant on one of their listings.
     */
    public function verifyKyc(User $user, TenantProfile $profile): bool
    {
        return $user->isPropertyManager() && $profile->leases()->whereHas('listing', fn ($q) => $q->where('owner_id', $user->id))->exists();
    }
}
