<?php

namespace App\Services\Marketplace\Billing;

use App\Models\MarketplaceOrder;
use App\Models\MarketplacePaymentEvent;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Audit\AuditLogger;
use App\Services\Marketplace\EntitlementService;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The ONLY place a marketplace order can become paid and the ONLY place access is granted or extended.
 *
 * A request is trusted only if its HMAC-SHA256 signature over the raw body verifies. Each event is stored once
 * ((provider, event_id) is unique), so a repeated event is acknowledged without side effects. The outcome does not
 * depend on arrival order: `paid` is final and never downgraded; `failed` can still become `paid` (the payer
 * retried); a late `pending` never overwrites either. The amount and currency in a paid event must equal the
 * order's, and fulfilment runs under row locks and a unique order_id so one order can never grant two windows.
 */
class PaymentEventProcessor
{
    public function __construct(
        private EntitlementService $vendorAccess,
        private CustomerEntitlementService $customerAccess,
        private AuditLogger $audit,
        private NotificationDispatcher $notifications,
    ) {}

    /** @return array{http:int, body:array<string,mixed>} */
    public function ingest(string $rawBody, ?string $signature): array
    {
        $secret = config('marketplace.billing.webhook_secret');
        if (! $secret) {
            return $this->reply(503, 'billing_not_configured', 'Marketplace billing webhooks are not configured.');
        }
        if (! $signature || ! hash_equals(SandboxGateway::sign($rawBody, $secret), strtolower(trim($signature)))) {
            return $this->reply(400, 'invalid_signature', 'Signature verification failed.');
        }

        $event = json_decode($rawBody, true);
        if (! is_array($event) || ! is_string($event['id'] ?? null) || $event['id'] === '' || strlen($event['id']) > 120
            || ! is_string($event['type'] ?? null) || ! is_string($event['data']['order_id'] ?? null) || $event['data']['order_id'] === '') {
            return $this->reply(422, 'invalid_event', 'The event is missing its id, type or order id.');
        }

        return DB::transaction(fn () => $this->process($event));
    }

    private function process(array $event): array
    {
        $provider = SandboxGateway::PROVIDER;
        $data = $event['data'];
        $now = now();

        // Insert-or-ignore then lock: a concurrent delivery of the same event id waits here and then sees it finished.
        DB::table('marketplace_payment_events')->insertOrIgnore([
            'provider' => $provider, 'event_id' => $event['id'], 'type' => $event['type'], 'provider_order_id' => $data['order_id'],
            'payload' => json_encode($event), 'status' => 'received', 'received_at' => $now,
            'occurred_at' => isset($event['created_at']) && is_numeric($event['created_at']) ? Carbon::createFromTimestampUTC((int) $event['created_at']) : null,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $row = MarketplacePaymentEvent::where('provider', $provider)->where('event_id', $event['id'])->lockForUpdate()->firstOrFail();
        if ($row->isFinal()) {
            return $this->reply(200, 'duplicate', 'Event already processed.', ['handled' => false, 'outcome' => 'duplicate', 'event_status' => $row->status]);
        }

        $order = MarketplaceOrder::where('provider_order_id', $data['order_id'])->lockForUpdate()->first();
        if (! $order) {
            // Not final: the provider's retry (same event id) is processed once the order exists.
            $row->update(['status' => 'unmatched', 'outcome' => 'unknown_order']);

            return $this->reply(202, 'unmatched', 'No order matches yet; the event is kept.', ['handled' => false, 'outcome' => 'unknown_order']);
        }
        $row->order_id = $order->id;

        [$status, $outcome] = match ($event['type']) {
            'payment.paid' => $this->paid($order, $data),
            'payment.failed' => $this->failed($order, $data),
            'payment.pending' => $this->pending($order),
            default => ['ignored', 'unsupported_type'],
        };

        $row->update(['status' => $status, 'outcome' => $outcome, 'processed_at' => now()]);

        return $this->reply(200, 'ok', 'Event processed.', ['handled' => $status === 'processed', 'outcome' => $outcome, 'order_status' => $order->fresh()->status]);
    }

    /** @return array{0:string,1:string} [event status, outcome] */
    private function paid(MarketplaceOrder $order, array $data): array
    {
        $paymentId = $data['payment_id'] ?? null;
        if (! is_string($paymentId) || $paymentId === '' || ! is_int($data['amount'] ?? null) || $data['amount'] !== $order->amount_paise || ($data['currency'] ?? null) !== $order->currency) {
            // Never grant access for an amount or currency we did not ask for.
            $this->audit->log('marketplace.payment_rejected', null, $order, ['reason' => 'amount_or_currency_mismatch', 'expected' => $order->amount_paise, 'received' => $data['amount'] ?? null]);

            return ['rejected', 'amount_or_currency_mismatch'];
        }
        if ($order->status === 'paid') {
            if ($order->provider_payment_id === $paymentId) {
                return ['ignored', 'already_paid'];
            }
            // The payer was charged twice for one order: no extra access, flagged for a manual refund.
            $this->audit->log('marketplace.duplicate_payment', null, $order, ['payment_id' => $paymentId, 'first_payment_id' => $order->provider_payment_id]);

            return ['ignored', 'second_payment_for_paid_order'];
        }

        $order->update(['status' => 'paid', 'paid_at' => now(), 'provider_payment_id' => $paymentId, 'failure_code' => null]);
        $this->fulfil($order);

        return ['processed', 'paid'];
    }

    private function failed(MarketplaceOrder $order, array $data): array
    {
        if ($order->status === 'paid') {
            return ['ignored', 'failed_after_paid'];
        }
        if ($order->status === 'failed') {
            return ['ignored', 'already_failed'];
        }
        $order->update(['status' => 'failed', 'failure_code' => substr((string) ($data['failure_code'] ?? 'payment_failed'), 0, 60)]);
        if ($payer = User::find($order->user_id)) {
            $this->notifications->notify($payer, 'marketplace', 'Payment failed', 'Your plan payment did not go through, so nothing was charged to your plan. You can try again at any time.');
        }

        return ['processed', 'failed'];
    }

    private function pending(MarketplaceOrder $order): array
    {
        if ($order->status !== 'created') {
            return ['ignored', 'stale_pending'];
        }
        $order->update(['status' => 'pending']);

        return ['processed', 'pending'];
    }

    /** Grant or extend access for a paid order. Runs inside the event transaction. */
    private function fulfil(MarketplaceOrder $order): void
    {
        if ($order->fulfilled_at) {
            return;
        }
        $plan = $order->plan;
        $payer = User::findOrFail($order->user_id);

        if ($order->audience === 'vendor') {
            // Serialise purchases per business so two paid orders chain instead of overlapping.
            $vendor = Vendor::whereKey($order->vendor_id)->lockForUpdate()->firstOrFail();
            $window = $this->vendorAccess->grantFromOrder($vendor, $payer, $order, $plan);
        } else {
            User::whereKey($payer->id)->lockForUpdate()->first();
            $window = $this->customerAccess->grantFromOrder($payer, $order, $plan);
        }

        $order->update(['fulfilled_at' => now()]);
        if ($order->audience === 'vendor' && ! $vendor->isVerified()) {
            // The payer was charged while the business is suspended or otherwise not verified. The window is recorded
            // (money was taken) but grants nothing public until the business is reinstated; staff decide on a refund.
            $this->audit->log('marketplace.payment_while_not_verified', $payer, $order, ['vendor_id' => $vendor->id, 'vendor_status' => $vendor->status, 'entitlement_id' => $window->id]);
            $this->notifications->notify($payer, 'marketplace', 'Payment received while your business is on hold',
                'We received your payment, but your business is not active right now, so the plan cannot be used until it is reinstated. Please contact support.');
        }
        $this->audit->log('marketplace.order_paid', $payer, $order, ['plan' => $plan->code, 'ends_at' => $window->ends_at->toIso8601String()]);
        $this->notifications->notifyStaff('marketplace.billing.view', 'Plan payment received', "{$payer->name} paid for the {$plan->code} plan (order #{$order->id}).");
        $this->notifications->notify($payer, 'marketplace', 'Payment received',
            'Your plan is active until '.$window->ends_at->copy()->timezone('Asia/Kolkata')->format('j M Y, g:i A').' IST.');
    }

    private function reply(int $http, string $code, string $message, array $extra = []): array
    {
        return ['http' => $http, 'body' => ['code' => $code, 'message' => $message] + $extra];
    }
}
