<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketplacePaymentEvent extends Model
{
    protected $fillable = ['provider', 'event_id', 'type', 'provider_order_id', 'order_id', 'payload', 'status', 'outcome', 'occurred_at', 'received_at', 'processed_at'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'occurred_at' => 'datetime', 'received_at' => 'datetime', 'processed_at' => 'datetime'];
    }

    /** Events that are finished: a repeat of one of these is acknowledged and skipped. */
    public function isFinal(): bool
    {
        return in_array($this->status, ['processed', 'ignored', 'rejected'], true);
    }
}
