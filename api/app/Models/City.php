<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class City extends Model
{
    protected $fillable = ['name', 'slug', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function localities()
    {
        return $this->hasMany(Locality::class);
    }

    public function listings()
    {
        return $this->hasMany(Listing::class);
    }
}
