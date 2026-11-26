<?php

namespace App\Models;

use App\Support\Catalog\ListingPhoto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CatalogListing extends Model
{
    protected $fillable = [
        'vendor_id', 'category_id', 'city_id', 'locality_id', 'title', 'slug', 'summary', 'description',
        'attributes', 'photo_path', 'photo_paths', 'video_path', 'status', 'published_at', 'expires_at', 'refreshed_at',
        'submitted_at', 'reviewed_by', 'reviewed_at', 'review_reason',
        'paused_at', 'pause_reason', 'edited_while_paused', 'lat', 'lng',
    ];

    protected function casts(): array
    {
        return [
            'attributes' => 'array',
            'photo_paths' => 'array',
            'published_at' => 'datetime',
            'expires_at' => 'datetime',
            'refreshed_at' => 'datetime',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'paused_at' => 'datetime',
            'edited_while_paused' => 'boolean',
            'lat' => 'float',
            'lng' => 'float',
        ];
    }

    protected static function booted(): void
    {
        // photo_path is always the gallery's cover. Code that only knows one photo (seeders, older writers) sets
        // photo_path alone; the gallery then falls back to that single photo.
        static::saving(function (self $listing) {
            if ($listing->isDirty('photo_paths')) {
                $paths = array_values(array_filter($listing->photo_paths ?? []));
                $listing->photo_paths = $paths ?: null;
                $listing->photo_path = $paths[0] ?? null;
            } elseif ($listing->isDirty('photo_path')) {
                $listing->photo_paths = null;
            }
        });
    }

    /** All photos in display order, cover first. */
    public function photoGallery(): array
    {
        return ListingPhoto::gallery($this->photo_paths, $this->photo_path);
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
