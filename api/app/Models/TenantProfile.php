<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TenantProfile extends Model
{
    protected $fillable = [
        'user_id', 'occupation', 'budget_locality',
        'kyc_status', 'kyc_document_path', 'kyc_rejection_reason', 'kyc_reviewed_at',
        'emergency_contact',
    ];

    protected function casts(): array
    {
        return ['kyc_reviewed_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function leases()
    {
        return $this->hasMany(Lease::class);
    }

    public function activeLease()
    {
        return $this->hasOne(Lease::class)->where('status', 'active')->latestOfMany();
    }

    /** The listing a tenant currently occupies, derived from their active lease. */
    public function currentListing()
    {
        return $this->activeLease?->listing;
    }

    public function rentPayments()
    {
        return $this->hasManyThrough(RentPayment::class, Lease::class);
    }

    public function maintenanceTickets()
    {
        return $this->hasMany(MaintenanceTicket::class);
    }
}
