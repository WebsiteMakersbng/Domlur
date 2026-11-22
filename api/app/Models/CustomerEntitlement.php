<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CustomerEntitlement extends Model
{
    protected $fillable = ['user_id', 'plan_id', 'order_id', 'starts_at', 'ends_at', 'status', 'source', 'reveal_limit'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'reveal_limit' => 'integer'];
    }

    /** starts_at <= now < ends_at and not revoked (UTC). */
    public function scopeActive(Builder $query): Builder
    {
        $now = now();

        return $query->where('status', 'active')->where('starts_at', '<=', $now)->where('ends_at', '>', $now);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function reveals()
    {
        return $this->hasMany(CustomerContactReveal::class);
    }
}
