<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CatalogBanner extends Model
{
    public const PLACEMENT_HOME_TOP = 'home_top';

    protected $fillable = [
        'vendor_id', 'title', 'alt_text', 'image_path', 'image_mime', 'target_url', 'placement',
        'starts_at', 'ends_at', 'status', 'review_reason', 'submitted_at', 'reviewed_by', 'reviewed_at',
    ];

    protected $hidden = ['image_path'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];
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
}
