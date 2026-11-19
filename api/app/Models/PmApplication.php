<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PmApplication extends Model
{
    protected $fillable = ['user_id', 'business_name', 'business_details', 'status', 'reviewed_by', 'reviewed_at'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function reviewedBy()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
