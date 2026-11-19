<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VisitRequest extends Model
{
    protected $fillable = ['listing_id', 'user_id', 'requested_at', 'preferred_at', 'scheduled_at', 'status', 'notes'];

    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'preferred_at' => 'datetime',
            'scheduled_at' => 'datetime',
        ];
    }

    public function listing()
    {
        return $this->belongsTo(Listing::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
