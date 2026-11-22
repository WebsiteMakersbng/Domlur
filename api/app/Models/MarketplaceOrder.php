<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** A marketplace plan purchase. Never a rent payment: see RentPayment for rent. */
class MarketplaceOrder extends Model
{
    protected $fillable = [
        'uuid', 'plan_id', 'audience', 'user_id', 'vendor_id', 'amount_paise', 'currency', 'status', 'provider',
        'provider_order_id', 'provider_payment_id', 'failure_code', 'idempotency_key', 'paid_at', 'fulfilled_at',
    ];

    protected function casts(): array
    {
        return ['paid_at' => 'datetime', 'fulfilled_at' => 'datetime', 'amount_paise' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $o) => $o->uuid ??= (string) Str::uuid());
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function plan()
    {
        return $this->belongsTo(MarketplacePlan::class, 'plan_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function events()
    {
        return $this->hasMany(MarketplacePaymentEvent::class, 'order_id');
    }
}
