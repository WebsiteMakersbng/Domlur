<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerContactReveal extends Model
{
    public $timestamps = false;

    protected $fillable = ['customer_entitlement_id', 'user_id', 'catalog_listing_id', 'revealed_at'];

    protected function casts(): array
    {
        return ['revealed_at' => 'datetime'];
    }
}
