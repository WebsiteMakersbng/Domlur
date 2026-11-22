<?php

namespace App\Services\Marketplace\Billing;

use App\Models\MarketplaceOrder;
use Illuminate\Support\Str;

/**
 * The only payment provider in this slice, and it never touches a network. It issues order ids; money
 * "moves" only when a signed event for that order reaches PaymentEventProcessor. There is no live gateway.
 */
class SandboxGateway
{
    public const PROVIDER = 'sandbox';

    public function createOrder(MarketplaceOrder $order): string
    {
        return 'sbx_order_'.Str::lower(Str::random(20));
    }

    /** Signature of a raw request body, as the sandbox provider would send it in X-Marketplace-Signature. */
    public static function sign(string $rawBody, string $secret): string
    {
        return hash_hmac('sha256', $rawBody, $secret);
    }
}
