<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    protected $fillable = ['code', 'type', 'value', 'expires_at', 'status', 'usage_limit', 'times_used'];

    protected function casts(): array
    {
        return ['expires_at' => 'date'];
    }
}
