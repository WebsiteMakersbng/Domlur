<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaseSignature extends Model
{
    protected $fillable = ['lease_id', 'user_id', 'signed_name', 'ip_address', 'signed_at'];

    protected function casts(): array
    {
        return ['signed_at' => 'datetime'];
    }

    public function lease()
    {
        return $this->belongsTo(Lease::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
