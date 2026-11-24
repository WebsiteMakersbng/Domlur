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

    /** Other APPROVED banners in the placement whose schedule overlaps [starts, ends). The one-banner-per-placement rule. */
    public static function placementConflicts(string $placement, $starts, $ends, int $excludeBannerId)
    {
        return static::where('placement', $placement)->where('status', 'approved')->where('id', '!=', $excludeBannerId)
            ->where('starts_at', '<', $ends)->where('ends_at', '>', $starts)->get(['id']);
    }
}
