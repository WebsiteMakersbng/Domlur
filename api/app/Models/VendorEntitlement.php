<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class VendorEntitlement extends Model
{
    protected $fillable = [
        'vendor_id', 'starts_at', 'ends_at', 'status', 'source', 'listing_limit', 'banner_limit', 'reason', 'granted_by', 'order_id', 'transition_applied_at',
    ];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'listing_limit' => 'integer', 'banner_limit' => 'integer', 'transition_applied_at' => 'datetime'];
    }

    /** UTC window check: starts_at <= now < ends_at and not revoked. */
    public function scopeActive(Builder $query): Builder
    {
        $now = now();

        return $query->where('status', 'active')->where('starts_at', '<=', $now)->where('ends_at', '>', $now);
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function grantedBy()
    {
        return $this->belongsTo(User::class, 'granted_by');
    }
}
