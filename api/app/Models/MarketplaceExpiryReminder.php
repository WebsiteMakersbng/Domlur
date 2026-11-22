<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketplaceExpiryReminder extends Model
{
    protected $fillable = ['kind', 'entitlement_id', 'user_id', 'days_before', 'in_app_sent_at', 'email_sent_at'];

    protected function casts(): array
    {
        return ['in_app_sent_at' => 'datetime', 'email_sent_at' => 'datetime'];
    }
}
