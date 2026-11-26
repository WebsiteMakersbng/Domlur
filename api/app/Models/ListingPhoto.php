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

    public function url(): string
    {
        if (str_starts_with($this->path, 'https://') || str_starts_with($this->path, 'http://')) {
            return $this->path;
        }

        // Uploads live on the public disk, but their read access follows the
        // listing's status. Use the API origin, not a frontend-relative URL.
        return route('listings.photos.show', ['listing' => $this->listing_id, 'photo' => $this->id]);
    }
}
