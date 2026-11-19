<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Locality extends Model
{
    protected $fillable = ['city_id', 'name', 'slug', 'lat', 'lng'];

    protected function casts(): array
    {
        // Same string-vs-number gap as Listing::casts() — MySQL's decimal
        // columns come back as PHP strings without this.
        return ['lat' => 'float', 'lng' => 'float'];
    }

    public function city()
    {
        return $this->belongsTo(City::class);
    }

    public function listings()
    {
        return $this->hasMany(Listing::class);
    }
}
