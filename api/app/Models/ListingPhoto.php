<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ListingPhoto extends Model
{
    public $timestamps = false;

    protected $fillable = ['listing_id', 'path', 'sort_order'];

    public function listing()
    {
        return $this->belongsTo(Listing::class);
    }
}
