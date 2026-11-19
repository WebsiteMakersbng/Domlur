<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The formal apply-to-rent pipeline — distinct from the lightweight `Lead`
 * model, which stays for casual "I'm interested" messages.
 */
class PropertyApplication extends Model
{
    public const TERMINAL_STATUSES = ['approved', 'rejected', 'withdrawn'];

    protected $fillable = ['user_id', 'listing_id', 'status', 'lease_id'];

    public function applicant()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function listing()
    {
        return $this->belongsTo(Listing::class);
    }

    public function lease()
    {
        return $this->belongsTo(Lease::class);
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, self::TERMINAL_STATUSES, true);
    }
}
