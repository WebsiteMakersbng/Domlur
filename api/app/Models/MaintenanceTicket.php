<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaintenanceTicket extends Model
{
    protected $fillable = [
        'tenant_profile_id', 'listing_id', 'category', 'description',
        'urgency', 'status', 'assigned_to', 'accepted_at', 'technician_notes', 'escalated_at',
    ];

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime', 'escalated_at' => 'datetime'];
    }

    public function tenantProfile()
    {
        return $this->belongsTo(TenantProfile::class);
    }

    public function listing()
    {
        return $this->belongsTo(Listing::class);
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function photos()
    {
        return $this->hasMany(MaintenanceTicketPhoto::class)->orderBy('sort_order');
    }
}
