<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Vendor extends Model
{
    public const DRAFT = 'draft';
    public const SUBMITTED = 'submitted';
    public const VERIFIED = 'verified';
    public const REJECTED = 'rejected';
    public const SUSPENDED = 'suspended';

    protected $fillable = [
        'name', 'slug', 'category_id', 'city_id', 'locality_id', 'description', 'status', 'status_reason',
        'submitted_at', 'reviewed_by', 'reviewed_at', 'suspended_by', 'suspended_at',
        'pending_profile', 'pending_profile_at',
    ];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'reviewed_at' => 'datetime', 'suspended_at' => 'datetime', 'pending_profile' => 'array', 'pending_profile_at' => 'datetime'];
    }

    public function category()
    {
        return $this->belongsTo(CatalogCategory::class, 'category_id');
    }

    public function city()
    {
        return $this->belongsTo(City::class);
    }

    public function locality()
    {
        return $this->belongsTo(Locality::class);
    }

    public function members()
    {
        return $this->belongsToMany(User::class, 'vendor_members')->withPivot('role')->withTimestamps();
    }

    public function contact()
    {
        return $this->hasOne(VendorContact::class);
    }

    public function entitlements()
    {
        return $this->hasMany(VendorEntitlement::class);
    }

    /** Named to match route parameter {listing} so scoped bindings resolve through this relation. */
    public function orders()
    {
        return $this->hasMany(MarketplaceOrder::class);
    }

    public function listings()
    {
        return $this->hasMany(CatalogListing::class);
    }

    public function banners()
    {
        return $this->hasMany(CatalogBanner::class);
    }

    /** Site visit requests and offers customers sent to this business. */
    public function enquiries()
    {
        return $this->hasMany(MarketplaceEnquiry::class);
    }

    /** True when $user is a member of this business (any role). */
    public function hasMember(\App\Models\User $user): bool
    {
        return $this->members()->where('users.id', $user->id)->exists();
    }

    public function isVerified(): bool
    {
        return $this->status === self::VERIFIED;
    }

    public function isSuspended(): bool
    {
        return $this->status === self::SUSPENDED;
    }

    /**
     * Vendors whose published content may be shown: verified AND inside an active entitlement window whose limits have been APPLIED.
     * A window that has started but not been applied yet (PlanTransitionService stamps transition_applied_at) may be a downgrade whose
     * excess items are still marked live, so such a business is not public until its window is applied. Public reads apply due windows
     * first, so this only bites when applying failed: then the business fails CLOSED instead of serving items above its limits.
     */
    public function scopePubliclyActive(Builder $query): Builder
    {
        return $query->where('status', self::VERIFIED)
            ->whereHas('entitlements', fn (Builder $e) => $e->active()->whereNotNull('transition_applied_at'));
    }
}
