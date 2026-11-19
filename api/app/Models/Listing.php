<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Listing extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'owner_id', 'type', 'city_id', 'locality_id', 'title', 'slug', 'description',
        'rent', 'deposit', 'maintenance', 'bhk', 'furnishing', 'meals_included', 'gender_preference', 'preferred_tenant', 'spots',
        'available_from', 'status', 'lat', 'lng',
        'metro_distance', 'bus_distance', 'grocery_distance', 'hospital_distance',
        'views', 'posted_at', 'bumped_at',
    ];

    protected function casts(): array
    {
        return [
            'available_from' => 'date',
            'posted_at' => 'datetime',
            'bumped_at' => 'datetime',
            'meals_included' => 'boolean',
            'rent' => 'integer',
            'deposit' => 'integer',
            'maintenance' => 'integer',
            'bhk' => 'integer',
            'spots' => 'integer',
            'views' => 'integer',
            'city_id' => 'integer',
            'locality_id' => 'integer',
            'owner_id' => 'integer',
            // Without this, MySQL's decimal columns come back as PHP strings,
            // which the mobile app's `as num?` cast rejects outright.
            'lat' => 'float',
            'lng' => 'float',
            'metro_distance' => 'float',
            'bus_distance' => 'float',
            'grocery_distance' => 'float',
            'hospital_distance' => 'float',
        ];
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function city()
    {
        return $this->belongsTo(City::class);
    }

    public function locality()
    {
        return $this->belongsTo(Locality::class);
    }

    public function photos()
    {
        return $this->hasMany(ListingPhoto::class)->orderBy('sort_order');
    }

    public function documents()
    {
        return $this->morphMany(Document::class, 'documentable')->latest();
    }

    public function amenities()
    {
        return $this->belongsToMany(Amenity::class, 'listing_amenities');
    }

    public function leads()
    {
        return $this->hasMany(Lead::class);
    }

    public function maintenanceTickets()
    {
        return $this->hasMany(MaintenanceTicket::class);
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

    public function pgSharingOptions()
    {
        return $this->hasMany(PgSharingOption::class)->orderBy('sharing');
    }

    public function favoritedBy()
    {
        return $this->belongsToMany(User::class, 'favorites')->withTimestamps();
    }

    /** Standard Indian rental convention when a PM hasn't set one — never
     *  silently treat a missing deposit as ₹0, that understates the real
     *  move-in cost a tenant will actually be asked for. */
    public function typicalDeposit(): int
    {
        return $this->deposit ?? $this->rent * 3;
    }

    public function moveInTotal(): int
    {
        return $this->rent + $this->typicalDeposit() + $this->maintenance;
    }
}
