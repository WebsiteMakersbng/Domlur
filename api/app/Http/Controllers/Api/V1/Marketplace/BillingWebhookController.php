<?php

namespace App\Http\Controllers\Api\V1\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\Billing\PaymentEventProcessor;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

/**
 * Server-to-server payment events for MARKETPLACE orders. Public route: the HMAC signature over the raw body is the
 * only credential. Separate from the rent webhook (/rent-payments/razorpay-webhook) and its secret.
 */
class BillingWebhookController extends Controller
{
    public function sandbox(Request $request, PaymentEventProcessor $processor)
    {
        $result = $processor->ingest($request->getContent(), $request->header('X-Marketplace-Signature'));
        $body = $result['body'];

        if ($result['http'] >= 400) {
            return ApiResponse::error($body['code'], $body['message'], $result['http']);
        }

        return ApiResponse::ok($body, status: $result['http']);
    }
}
