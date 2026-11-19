<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Null listing_id = broadcast to every tenant currently leasing any of this PM's listings. */
class Announcement extends Model
{
    protected $fillable = ['posted_by', 'listing_id', 'title', 'body', 'type'];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'posted_by' => 'integer',
            'listing_id' => 'integer',
        ];
    }

    public function postedBy()
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function listing()
    {
        return $this->belongsTo(Listing::class);
    }
}
