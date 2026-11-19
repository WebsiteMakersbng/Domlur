<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A single sharing-tier price row for a PG listing.
 *
 * `sharing` is the number of occupants who share a room (1 = private,
 * 2 = two people share, …, 6 = six people share). `rent` and `deposit`
 * are the amounts charged for that specific tier.
 */
class PgSharingOption extends Model
{
    protected $table = 'pg_sharing_options';

    protected $fillable = [
        'listing_id',
        'sharing',
        'rent',
        'deposit',
    ];

    protected function casts(): array
    {
        return [
            'sharing' => 'integer',
            'rent'    => 'integer',
            'deposit' => 'integer',
        ];
    }

    public function listing()
    {
        return $this->belongsTo(Listing::class);
    }
}
