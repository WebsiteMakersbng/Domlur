<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** PRIVATE business contact. Never serialised by a public resource; see VendorPresenter. */
class VendorContact extends Model
{
    protected $fillable = ['vendor_id', 'phone', 'email', 'consent_at'];

    protected $hidden = ['phone', 'email'];

    protected function casts(): array
    {
        return ['consent_at' => 'datetime'];
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }
}
