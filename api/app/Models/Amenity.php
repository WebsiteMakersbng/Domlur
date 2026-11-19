<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Amenity extends Model
{
    public $timestamps = false;

    protected $fillable = ['name', 'slug', 'icon'];

    public function listings()
    {
        return $this->belongsToMany(Listing::class, 'listing_amenities');
    }
}
