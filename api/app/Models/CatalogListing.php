<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CatalogListing extends Model
{
    protected $fillable = [
        'category_id', 'city_id', 'locality_id', 'title', 'slug', 'summary', 'description',
        'attributes', 'status', 'published_at', 'expires_at', 'refreshed_at',
    ];

    protected function casts(): array
    {
        return [
            'attributes' => 'array',
            'published_at' => 'datetime',
            'expires_at' => 'datetime',
            'refreshed_at' => 'datetime',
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
            ->whereHas('category', fn (Builder $c) => $c->whereNull('archived_at'));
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
