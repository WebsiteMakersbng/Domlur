<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ListingReport extends Model
{
    /** Same reasons a visitor can give for a directory listing, so staff triage both queues the same way. */
    public const REASONS = MarketplaceReport::REASONS;

    protected $fillable = ['listing_id', 'reporter_id', 'reason_code', 'details', 'status', 'open_key', 'handled_by', 'handled_at'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }

    public function listing()
    {
        return $this->belongsTo(Listing::class);
    }

    public function reporter()
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }
}
