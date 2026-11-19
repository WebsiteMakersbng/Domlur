<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lead extends Model
{
    protected $fillable = [
        'listing_id', 'user_id', 'name', 'phone', 'message',
        'preferred_move_date', 'occupancy', 'source', 'status',
    ];

    protected function casts(): array
    {
        return ['preferred_move_date' => 'date'];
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
