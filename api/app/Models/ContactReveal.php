<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContactReveal extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'listing_id', 'revealed_at'];

    protected function casts(): array
    {
        return ['revealed_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function listing()
    {
        return $this->belongsTo(Listing::class);
    }
}
