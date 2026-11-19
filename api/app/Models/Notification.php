<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A domain notification row — not Laravel's built-in notification system. */
class Notification extends Model
{
    protected $fillable = ['user_id', 'title', 'message', 'type', 'read_at'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
