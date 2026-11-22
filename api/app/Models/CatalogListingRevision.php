<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CatalogListingRevision extends Model
{
    protected $fillable = ['listing_id', 'data', 'status', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_reason'];

    protected function casts(): array
    {
        return ['data' => 'array', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function listing()
    {
        return $this->belongsTo(CatalogListing::class, 'listing_id');
    }
}
