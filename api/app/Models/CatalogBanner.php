<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CatalogBanner extends Model
{
    public const PLACEMENT_HOME_TOP = 'home_top';

    public const PLACEMENT_BROWSE_TOP = 'browse_top';

    protected $fillable = [
        'vendor_id', 'title', 'alt_text', 'image_path', 'image_mime', 'target_url', 'placement',
        'starts_at', 'ends_at', 'status', 'review_reason', 'submitted_at', 'reviewed_by', 'reviewed_at',
        'paused_at', 'pause_reason', 'edited_while_paused', 'approved_at',
    ];

    protected $hidden = ['image_path'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime', 'paused_at' => 'datetime', 'approved_at' => 'datetime', 'edited_while_paused' => 'boolean'];
    }

    /** Publicly showable now: approved, inside its schedule, by a verified vendor with an active plan. */
    public function scopeShowable(Builder $query): Builder
    {
        $now = now();

        return $query->where('status', 'approved')
            ->where('starts_at', '<=', $now)->where('ends_at', '>', $now)
            ->whereHas('vendor', fn (Builder $v) => $v->publiclyActive());
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function revisions()
    {
        return $this->hasMany(CatalogBannerRevision::class, 'banner_id');
    }

    /** The newest revision, whatever its state (the vendor UI shows it while it is pending or rejected). */
    public function latestRevision()
    {
        return $this->hasOne(CatalogBannerRevision::class, 'banner_id')->latestOfMany();
    }

    /** The placement of one category's results page, e.g. "cat:vehicles". */
    public static function categoryPlacement(string $slug): string
    {
        return config('marketplace.banners.category_placement_prefix').$slug;
    }

    public static function isCategoryPlacement(string $placement): bool
    {
        return str_starts_with($placement, config('marketplace.banners.category_placement_prefix'));
    }

    /** How many approved banners may overlap in time in this placement (the home strip holds 1, result pages up to 3). */
    public static function slotCapacity(string $placement): int
    {
        $capacity = config('marketplace.banners.slot_capacity', []);

        return max(1, (int) ($capacity[$placement] ?? (self::isCategoryPlacement($placement) ? ($capacity['category'] ?? 1) : 1)));
    }

    /**
     * Other APPROVED banners that stand in the way of [starts, ends) in this placement: empty while the placement still
     * has a free slot, otherwise the overlapping banners. With a capacity of 1 this is the original one-banner rule. With a
     * larger capacity it is deliberately cautious: it counts every banner overlapping the range, so it can refuse a
     * schedule that would in fact have fitted, but it can never let a placement exceed its capacity.
     */
    public static function placementConflicts(string $placement, $starts, $ends, int $excludeBannerId)
    {
        $overlapping = static::where('placement', $placement)->where('status', 'approved')->where('id', '!=', $excludeBannerId)
            ->where('starts_at', '<', $ends)->where('ends_at', '>', $starts)->get(['id']);

        return $overlapping->count() >= static::slotCapacity($placement) ? $overlapping : $overlapping->take(0);
    }
}
