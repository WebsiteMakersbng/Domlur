<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CatalogBannerRevision extends Model
{
    protected $fillable = [
        'banner_id', 'title', 'alt_text', 'target_url', 'starts_at', 'ends_at', 'image_path', 'image_mime',
        'status', 'pending_for', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_reason',
    ];

    protected $hidden = ['image_path'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function banner()
    {
        return $this->belongsTo(CatalogBanner::class, 'banner_id');
    }
}
