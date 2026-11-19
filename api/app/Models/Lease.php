<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lease extends Model
{
    public const DEFAULT_CHECKLIST = [
        'utilities_connected' => false,
        'keys_handed_over' => false,
        'inspection_done' => false,
        'meter_readings_recorded' => false,
    ];

    protected $fillable = [
        'tenant_profile_id', 'listing_id', 'start_date', 'end_date',
        'rent_amount', 'deposit_amount', 'status', 'renewal_requested_at',
        'move_in_checklist', 'move_out_checklist', 'deposit_status', 'deposit_deductions',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'renewal_requested_at' => 'datetime',
            'move_in_checklist' => 'array',
            'move_out_checklist' => 'array',
            'deposit_deductions' => 'array',
        ];
    }

    public function moveInChecklist(): array
    {
        return $this->move_in_checklist ?? self::DEFAULT_CHECKLIST;
    }

    public function moveOutChecklist(): array
    {
        return $this->move_out_checklist ?? self::DEFAULT_CHECKLIST;
    }

    public function tenantProfile()
    {
        return $this->belongsTo(TenantProfile::class);
    }

    public function listing()
    {
        return $this->belongsTo(Listing::class);
    }

    public function rentPayments()
    {
        return $this->hasMany(RentPayment::class);
    }

    public function documents()
    {
        return $this->morphMany(Document::class, 'documentable')->latest();
    }

    public function signatures()
    {
        return $this->hasMany(LeaseSignature::class);
    }
}
