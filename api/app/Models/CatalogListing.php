<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CatalogListing extends Model
{
    protected $fillable = [
        'vendor_id', 'category_id', 'city_id', 'locality_id', 'title', 'slug', 'summary', 'description',
        'attributes', 'status', 'published_at', 'expires_at', 'refreshed_at',
        'submitted_at', 'reviewed_by', 'reviewed_at', 'review_reason',
        'paused_at', 'pause_reason', 'edited_while_paused',
    ];

    protected function casts(): array
    {
        return [
            'attributes' => 'array',
            'published_at' => 'datetime',
            'expires_at' => 'datetime',
            'refreshed_at' => 'datetime',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'paused_at' => 'datetime',
            'edited_while_paused' => 'boolean',
        ];
    }

    /**
     * The single definition of "publicly visible": published, already live,
     * not expired, and in a non-archived category. Every public read and every
     * count goes through this scope — never re-implement it elsewhere.
     */
    public function scopeEligible(Builder $query): Builder
    {
        $now = now();

        return $query
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', $now)
            ->where(fn (Builder $w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', $now))
            ->whereHas('category', fn (Builder $c) => $c->whereNull('archived_at'))
            // Vendor-owned content is only visible while its vendor is verified (not suspended) AND inside an
            // active entitlement window. Legacy / demo listings without a vendor are unaffected.
            ->where(fn (Builder $v) => $v->whereNull('vendor_id')
                ->orWhereHas('vendor', fn (Builder $x) => $x->publiclyActive()));
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function revisions()
    {
        return $this->hasMany(CatalogListingRevision::class, 'listing_id');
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
}
