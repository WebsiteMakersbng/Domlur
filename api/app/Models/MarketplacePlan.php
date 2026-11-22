<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketplacePlan extends Model
{
    protected $fillable = ['code', 'audience', 'name', 'duration_days', 'price_paise', 'currency', 'reveal_limit', 'listing_limit', 'banner_limit', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'duration_days' => 'integer', 'price_paise' => 'integer'];
    }
}
