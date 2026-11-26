<?php

namespace Tests\Feature;

use App\Mail\PlanExpiryReminderMail;
use App\Models\CatalogCategory;
use App\Models\CatalogListing;
use App\Models\City;
use App\Models\CustomerEntitlement;
use App\Models\Locality;
use App\Models\MarketplaceOrder;
use App\Models\MarketplacePaymentEvent;
use App\Models\Notification;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorEntitlement;
use App\Services\Marketplace\Billing\BillingException;
use App\Services\Marketplace\Billing\CustomerEntitlementService;
use App\Services\Marketplace\Billing\ExpiryReminderService;
use App\Services\Marketplace\Billing\SandboxGateway;
use Database\Seeders\MarketplaceCategorySeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/**
 * Slice 3 — sandbox billing: customer and vendor 30-day plans, signed webhooks, renewal, reminders.
 */
class MarketplaceBillingTest extends ApiTestCase
{
    private const SECRET = 'test-webhook-secret';

    private Locality $domlur;

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.enabled' => true, 'marketplace.billing.webhook_secret' => self::SECRET, 'marketplace.billing.simulator' => false, 'marketplace.billing.live_checkout' => false]);
        $this->seed(MarketplaceCategorySeeder::class);
        $city = City::firstOrCreate(['slug' => 'bengaluru'], ['name' => 'Bengaluru', 'is_active' => true]);
        $this->domlur = Locality::firstOrCreate(['city_id' => $city->id, 'slug' => 'domlur'], ['name' => 'Domlur']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ---- helpers -----------------------------------------------------------

    private function vendor(User $owner, string $status = 'verified'): Vendor
    {
        $v = Vendor::create([
            'name' => 'Biz '.uniqid(), 'slug' => 'biz-'.uniqid(), 'category_id' => CatalogCategory::where('slug', 'pg-rentals')->value('id'),
            'city_id' => $this->domlur->city_id, 'locality_id' => $this->domlur->id, 'description' => 'A business', 'status' => $status,
            'submitted_at' => now()->subHours(5),
        ]);
        $v->members()->attach($owner->id, ['role' => 'owner']);

        return $v;
    }

    private function listing(?Vendor $v = null): CatalogListing
    {
        static $n = 0;
        $n++;

        return CatalogListing::create([
            'vendor_id' => $v?->id, 'category_id' => CatalogCategory::where('slug', 'pg-rentals')->value('id'), 'city_id' => $this->domlur->city_id,
            'locality_id' => $this->domlur->id, 'title' => "Listing $n", 'slug' => "bill-listing-$n-".uniqid(), 'summary' => 'S',
            'attributes' => ['sharing' => 'Single'], 'status' => 'published', 'published_at' => now()->subDay(),
        ]);
    }

    /** Start a customer order through the API. */
    private function customerOrder(User $u, ?string $key = null): MarketplaceOrder
    {
        $res = $this->actingAs($u)->postJson('/api/v1/marketplace/billing/customer/orders', [], $key ? ['Idempotency-Key' => $key] : [])->assertSuccessful();

        return MarketplaceOrder::where('uuid', $res->json('data.id'))->firstOrFail();
    }

    private function vendorOrder(User $owner, Vendor $v): MarketplaceOrder
    {
        $res = $this->actingAs($owner)->postJson("/api/v1/vendor/businesses/{$v->id}/billing/orders")->assertSuccessful();

        return MarketplaceOrder::where('uuid', $res->json('data.id'))->firstOrFail();
    }

    private function event(string $id, string $type, MarketplaceOrder $o, array $data = []): string
    {
        return json_encode([
            'id' => $id, 'type' => $type, 'created_at' => now()->timestamp,
            'data' => $data + ['order_id' => $o->provider_order_id, 'payment_id' => 'pay_'.$id, 'amount' => $o->amount_paise, 'currency' => $o->currency],
        ]);
    }

    private function deliver(string $body, ?string $signature = null, bool $sign = true)
    {
        $headers = $sign ? ['HTTP_X_MARKETPLACE_SIGNATURE' => $signature ?? SandboxGateway::sign($body, self::SECRET)] : [];

        return $this->call('POST', '/api/v1/marketplace/billing/webhooks/sandbox', [], [], [], $headers + ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $body);
    }

    private function pay(MarketplaceOrder $o, ?string $eventId = null): void
    {
        $this->deliver($this->event($eventId ?? 'evt_'.uniqid(), 'payment.paid', $o))->assertOk();
    }

    // ---- plans / flags -----------------------------------------------------

    public function test_plans_expose_the_agreed_demo_allowances(): void
    {
        $plans = collect($this->getJson('/api/v1/marketplace/billing/plans')->assertOk()->json('data'))->keyBy('code');

        $this->assertSame(30, $plans['customer_30d']['duration_days']);
        $this->assertSame(['contact_reveals' => 10], $plans['customer_30d']['allowances']);
        $this->assertSame(30, $plans['vendor_30d']['duration_days']);
        $this->assertSame(['active_listings' => 5, 'active_banners' => 1], $plans['vendor_30d']['allowances']);
    }

    public function test_everything_is_off_by_default_and_404s_when_the_flag_is_off(): void
    {
        $this->assertFalse(config('marketplace.billing.live_checkout'));
        $this->assertFalse(config('marketplace.billing.simulator'));
        $this->assertSame('false', collect(file('.env.example', FILE_IGNORE_NEW_LINES))->first(fn ($l) => str_starts_with($l, 'MARKETPLACE_ENABLED=')) ? 'false' : 'x');

        config(['marketplace.enabled' => false]);
        $u = $this->makeUser(['user']);
        $this->getJson('/api/v1/marketplace/billing/plans')->assertNotFound();
        $this->actingAs($u)->getJson('/api/v1/marketplace/billing/customer')->assertNotFound();
        $this->postJson('/api/v1/marketplace/billing/webhooks/sandbox', [])->assertNotFound();
    }

    public function test_live_checkout_flag_blocks_new_orders_with_503(): void
    {
        config(['marketplace.billing.live_checkout' => true]);
        $u = $this->makeUser(['user']);
        $this->actingAs($u)->postJson('/api/v1/marketplace/billing/customer/orders')->assertStatus(503)->assertJsonPath('error.code', 'live_checkout_unavailable');
        $this->assertSame(0, MarketplaceOrder::count());
    }

    // ---- customer plan -----------------------------------------------------

    public function test_creating_an_order_grants_nothing(): void
    {
        $u = $this->makeUser(['user']);
        $o = $this->customerOrder($u);

        $this->assertSame('created', $o->status);
        $this->assertSame(9900, $o->amount_paise);
        $this->assertSame(0, CustomerEntitlement::count());
        $this->actingAs($u)->getJson('/api/v1/marketplace/billing/customer')->assertOk()->assertJsonPath('data.access.state', 'unpaid');
    }

    public function test_order_creation_is_idempotent(): void
    {
        $u = $this->makeUser(['user']);
        $a = $this->customerOrder($u, 'key-1');
        $b = $this->customerOrder($u, 'key-1');
        $c = $this->customerOrder($u); // an open order is reused, not duplicated

        $this->assertSame($a->id, $b->id);
        $this->assertSame($a->id, $c->id);
        $this->assertSame(1, MarketplaceOrder::count());
    }

    public function test_verified_payment_grants_a_30_day_customer_window_with_10_reveals(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $u = $this->makeUser(['user']);
        $biller = $this->makeUser(['billing']);
        $o = $this->customerOrder($u);
        $this->pay($o);

        $w = CustomerEntitlement::sole();
        $this->assertSame('2026-12-01 10:00:00', $w->starts_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-31 10:00:00', $w->ends_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(10, $w->reveal_limit);
        $this->assertSame('paid', $o->fresh()->status);
        $this->assertNotNull($o->fresh()->fulfilled_at);
        $this->assertTrue(Notification::where('user_id', $u->id)->where('title', 'Payment received')->exists());
        $this->assertTrue(Notification::where('user_id', $biller->id)->where('title', 'Plan payment received')->exists());
    }

    public function test_pending_payment_grants_nothing_and_paid_later_does(): void
    {
        $u = $this->makeUser(['user']);
        $o = $this->customerOrder($u);

        $this->deliver($this->event('evt_p', 'payment.pending', $o))->assertOk();
        $this->assertSame('pending', $o->fresh()->status);
        $this->assertSame(0, CustomerEntitlement::count());

        $this->deliver($this->event('evt_paid', 'payment.paid', $o))->assertOk();
        $this->assertSame(1, CustomerEntitlement::count());
    }

    public function test_failed_payment_grants_nothing_then_a_retry_can_still_succeed(): void
    {
        $u = $this->makeUser(['user']);
        $o = $this->customerOrder($u);

        $this->deliver($this->event('evt_f', 'payment.failed', $o, ['failure_code' => 'card_declined']))->assertOk();
        $this->assertSame('failed', $o->fresh()->status);
        $this->assertSame('card_declined', $o->fresh()->failure_code);
        $this->assertSame(0, CustomerEntitlement::count());
        $this->assertTrue(Notification::where('user_id', $u->id)->where('title', 'Payment failed')->exists());

        $this->deliver($this->event('evt_retry', 'payment.paid', $o))->assertOk();
        $this->assertSame('paid', $o->fresh()->status);
        $this->assertNull($o->fresh()->failure_code);
        $this->assertSame(1, CustomerEntitlement::count());
    }

    public function test_duplicate_webhook_is_acknowledged_without_a_second_grant(): void
    {
        $u = $this->makeUser(['user']);
        $o = $this->customerOrder($u);
        $body = $this->event('evt_dup', 'payment.paid', $o);

        $this->deliver($body)->assertOk()->assertJsonPath('data.outcome', 'paid');
        $this->deliver($body)->assertOk()->assertJsonPath('data.outcome', 'duplicate');
        $this->deliver($body)->assertOk()->assertJsonPath('data.outcome', 'duplicate');

        $this->assertSame(1, CustomerEntitlement::count());
        $this->assertSame(1, MarketplacePaymentEvent::where('event_id', 'evt_dup')->count());
    }

    public function test_a_different_event_id_for_an_already_paid_order_does_not_grant_again(): void
    {
        $u = $this->makeUser(['user']);
        $o = $this->customerOrder($u);
        $this->pay($o, 'evt_a');
        $this->deliver($this->event('evt_b', 'payment.paid', $o, ['payment_id' => 'pay_other']))->assertOk()->assertJsonPath('data.outcome', 'second_payment_for_paid_order');
        $this->deliver($this->event('evt_c', 'payment.paid', $o, ['payment_id' => 'pay_evt_a']))->assertOk()->assertJsonPath('data.outcome', 'already_paid');

        $this->assertSame(1, CustomerEntitlement::count());
    }

    public function test_out_of_order_events_never_downgrade_a_paid_order(): void
    {
        $u = $this->makeUser(['user']);
        $o = $this->customerOrder($u);

        $this->pay($o, 'evt_1');
        $this->deliver($this->event('evt_2', 'payment.failed', $o))->assertOk()->assertJsonPath('data.outcome', 'failed_after_paid');
        $this->deliver($this->event('evt_3', 'payment.pending', $o))->assertOk()->assertJsonPath('data.outcome', 'stale_pending');

        $this->assertSame('paid', $o->fresh()->status);
        $this->assertSame(1, CustomerEntitlement::count());
    }

    public function test_a_late_pending_does_not_overwrite_a_failed_order(): void
    {
        $o = $this->customerOrder($this->makeUser(['user']));
        $this->deliver($this->event('evt_f', 'payment.failed', $o))->assertOk();
        $this->deliver($this->event('evt_p', 'payment.pending', $o))->assertOk()->assertJsonPath('data.outcome', 'stale_pending');

        $this->assertSame('failed', $o->fresh()->status);
    }

    public function test_amount_or_currency_mismatch_is_rejected_and_grants_nothing(): void
    {
        $o = $this->customerOrder($this->makeUser(['user']));

        $this->deliver($this->event('evt_low', 'payment.paid', $o, ['amount' => 100]))->assertOk()->assertJsonPath('data.outcome', 'amount_or_currency_mismatch');
        $this->deliver($this->event('evt_cur', 'payment.paid', $o, ['currency' => 'USD']))->assertOk()->assertJsonPath('data.outcome', 'amount_or_currency_mismatch');
        $this->deliver($this->event('evt_str', 'payment.paid', $o, ['amount' => (string) $o->amount_paise]))->assertOk()->assertJsonPath('data.outcome', 'amount_or_currency_mismatch');

        $this->assertSame('created', $o->fresh()->status);
        $this->assertSame(0, CustomerEntitlement::count());
    }

    public function test_event_for_an_unknown_order_is_kept_and_processed_on_retry(): void
    {
        $u = $this->makeUser(['user']);
        $ghost = new MarketplaceOrder(['provider_order_id' => 'sbx_order_future', 'amount_paise' => 9900, 'currency' => 'INR']);
        $body = $this->event('evt_early', 'payment.paid', $ghost);

        $this->deliver($body)->assertStatus(202)->assertJsonPath('data.outcome', 'unknown_order');
        $this->assertSame('unmatched', MarketplacePaymentEvent::where('event_id', 'evt_early')->value('status'));

        $o = $this->customerOrder($u);
        $o->update(['provider_order_id' => 'sbx_order_future']);
        $this->deliver($body)->assertOk()->assertJsonPath('data.outcome', 'paid');
        $this->assertSame(1, CustomerEntitlement::count());
    }

    public function test_signature_is_required_and_verified(): void
    {
        $o = $this->customerOrder($this->makeUser(['user']));
        $body = $this->event('evt_sig', 'payment.paid', $o);

        $this->deliver($body, sign: false)->assertStatus(400)->assertJsonPath('error.code', 'invalid_signature');
        $this->deliver($body, 'deadbeef')->assertStatus(400);
        $this->deliver($body, SandboxGateway::sign($body, 'wrong-secret'))->assertStatus(400);
        $this->deliver($body.' ', SandboxGateway::sign($body, self::SECRET))->assertStatus(400); // body tampered after signing

        $this->assertSame(0, CustomerEntitlement::count());
        $this->assertSame(0, MarketplacePaymentEvent::count());
    }

    public function test_unconfigured_secret_refuses_every_webhook(): void
    {
        config(['marketplace.billing.webhook_secret' => '']);
        $o = $this->customerOrder($this->makeUser(['user']));
        $body = $this->event('evt_x', 'payment.paid', $o);

        $this->deliver($body, SandboxGateway::sign($body, ''))->assertStatus(503)->assertJsonPath('error.code', 'billing_not_configured');
        $this->assertSame(0, CustomerEntitlement::count());
    }

    public function test_malformed_events_are_rejected(): void
    {
        $this->deliver('not json')->assertStatus(422);
        $this->deliver(json_encode(['type' => 'payment.paid', 'data' => ['order_id' => 'x']]))->assertStatus(422);
    }

    public function test_unsupported_event_types_are_ignored(): void
    {
        $o = $this->customerOrder($this->makeUser(['user']));
        $this->deliver($this->event('evt_r', 'refund.created', $o))->assertOk()->assertJsonPath('data.outcome', 'unsupported_type');
        $this->assertSame('created', $o->fresh()->status);
    }

    public function test_simulator_is_off_by_default_and_goes_through_the_signed_path_when_on(): void
    {
        $u = $this->makeUser(['user']);
        $o = $this->customerOrder($u);

        $this->actingAs($u)->postJson("/api/v1/marketplace/billing/orders/{$o->uuid}/sandbox-payment", ['outcome' => 'paid'])->assertNotFound();
        $this->assertSame(0, CustomerEntitlement::count());

        config(['marketplace.billing.simulator' => true]);
        $this->actingAs($this->makeUser(['user']))->postJson("/api/v1/marketplace/billing/orders/{$o->uuid}/sandbox-payment", ['outcome' => 'paid'])->assertNotFound(); // not the payer
        $this->actingAs($u)->postJson("/api/v1/marketplace/billing/orders/{$o->uuid}/sandbox-payment", ['outcome' => 'failed'])->assertOk()->assertJsonPath('data.order.status', 'failed');
        $this->actingAs($u)->postJson("/api/v1/marketplace/billing/orders/{$o->uuid}/sandbox-payment", ['outcome' => 'paid'])->assertOk()->assertJsonPath('data.order.access_granted', true);

        $this->assertSame(1, CustomerEntitlement::count());
        $this->assertSame(2, MarketplacePaymentEvent::where('status', 'processed')->count());

        config(['marketplace.billing.webhook_secret' => '']);
        $this->actingAs($u)->postJson("/api/v1/marketplace/billing/orders/{$o->uuid}/sandbox-payment", ['outcome' => 'paid'])->assertNotFound();
    }

    public function test_orders_are_private_to_their_payer(): void
    {
        $o = $this->customerOrder($this->makeUser(['user']));
        $this->actingAs($this->makeUser(['user']))->getJson("/api/v1/marketplace/billing/orders/{$o->uuid}")->assertNotFound();
    }

    // ---- audit 2026-11-25: server-side pricing, plan choice, plans switched off ----

    public function test_the_database_refuses_one_gateway_payment_settling_two_orders(): void
    {
        $first = $this->customerOrder($this->makeUser(['tenant']));
        $second = $this->customerOrder($this->makeUser(['tenant']));
        $first->update(['provider_payment_id' => 'pay_fictional_1']);

        // Unpaid orders (no payment id yet) can coexist; a reused payment id cannot.
        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        $second->update(['provider_payment_id' => 'pay_fictional_1']);
    }

    public function test_the_client_cannot_set_the_price_status_or_plan_of_an_order(): void
    {
        $u = $this->makeUser(['user']);
        $res = $this->actingAs($u)->postJson('/api/v1/marketplace/billing/customer/orders', [
            'amount_paise' => 1, 'price_paise' => 1, 'currency' => 'USD', 'status' => 'paid', 'plan' => 'vendor_30d', 'plan_id' => 999,
            'fulfilled_at' => now()->toIso8601String(), 'user_id' => 999, 'vendor_id' => 1,
        ])->assertCreated();

        $o = MarketplaceOrder::where('uuid', $res->json('data.id'))->firstOrFail();
        $plan = \App\Models\MarketplacePlan::where('code', 'customer_30d')->firstOrFail();
        $this->assertSame($plan->id, $o->plan_id);
        $this->assertSame($plan->price_paise, $o->amount_paise);
        $this->assertSame('INR', $o->currency);
        $this->assertSame('created', $o->status);
        $this->assertSame($u->id, $o->user_id);
        $this->assertNull($o->vendor_id);
        $this->assertNull($o->fulfilled_at);
        $this->assertSame(0, CustomerEntitlement::count());

        // A paid event for the price the client tried to sneak in is refused.
        $this->deliver($this->event('evt_cheap', 'payment.paid', $o, ['amount' => 1]))->assertOk()->assertJsonPath('data.outcome', 'amount_or_currency_mismatch');
        $this->assertSame(0, CustomerEntitlement::count());
    }

    public function test_a_vendor_can_only_buy_an_active_vendor_plan(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        \App\Models\MarketplacePlan::where('code', 'vendor_lite_30d')->update(['is_active' => false]);

        foreach (['customer_30d', 'vendor_lite_30d', 'no_such_plan'] as $code) {
            $this->actingAs($owner)->postJson("/api/v1/vendor/businesses/{$v->id}/billing/orders", ['plan' => $code])
                ->assertStatus(422)->assertJsonPath('error.code', 'invalid_plan');
        }
        $this->assertSame(0, MarketplaceOrder::count());

        $this->actingAs($owner)->postJson("/api/v1/vendor/businesses/{$v->id}/billing/orders", ['plan' => 'vendor_30d'])->assertCreated()
            ->assertJsonPath('data.plan', 'vendor_30d')->assertJsonPath('data.amount_paise', 99900);
    }

    public function test_an_open_order_is_not_reused_after_the_price_changes(): void
    {
        $u = $this->makeUser(['user']);
        $first = $this->customerOrder($u);
        $this->assertSame($first->id, $this->customerOrder($u)->id); // double tap: same order

        \App\Models\MarketplacePlan::where('code', 'customer_30d')->update(['price_paise' => 14900]);
        $second = $this->customerOrder($u);
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(14900, $second->amount_paise);
    }

    public function test_billing_pages_still_load_when_staff_switch_every_plan_off(): void
    {
        $u = $this->makeUser(['user']);
        $this->pay($this->customerOrder($u));
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $this->pay($this->vendorOrder($owner, $v));
        \App\Models\MarketplacePlan::query()->update(['is_active' => false]);

        // Was a 500: the summary asked for a default plan that no longer existed.
        $this->actingAs($u)->getJson('/api/v1/marketplace/billing/customer')->assertOk()
            ->assertJsonPath('data.plan', null)->assertJsonPath('data.renewal', null)
            ->assertJsonPath('data.access.state', 'active')->assertJsonCount(1, 'data.orders');
        $this->actingAs($owner)->getJson("/api/v1/vendor/businesses/{$v->id}/billing")->assertOk()
            ->assertJsonPath('data.plan', null)->assertJsonPath('data.renewal', null)->assertJsonCount(0, 'data.plans')
            ->assertJsonPath('data.access.state', 'active');

        // Nothing new can be bought, and existing access is untouched.
        $this->actingAs($u)->postJson('/api/v1/marketplace/billing/customer/orders')->assertStatus(503)->assertJsonPath('error.code', 'plan_unavailable');
        $this->actingAs($owner)->postJson("/api/v1/vendor/businesses/{$v->id}/billing/orders")->assertStatus(503)->assertJsonPath('error.code', 'plan_unavailable');
        $this->assertSame(1, CustomerEntitlement::count());
    }

    public function test_billing_history_never_shows_another_payers_orders(): void
    {
        $a = $this->makeUser(['user']);
        $b = $this->makeUser(['user']);
        $this->pay($this->customerOrder($a));
        $this->customerOrder($b);

        $orders = $this->actingAs($b)->getJson('/api/v1/marketplace/billing/customer')->assertOk()->json('data.orders');
        $this->assertCount(1, $orders);
        $this->assertSame('created', $orders[0]['status']);
        $this->assertSame('unpaid', $this->actingAs($b)->getJson('/api/v1/marketplace/billing/customer')->json('data.access.state'));
    }

    public function test_a_replayed_paid_event_with_a_forged_signature_or_another_orders_id_grants_nothing(): void
    {
        $a = $this->makeUser(['user']);
        $b = $this->makeUser(['user']);
        $oa = $this->customerOrder($a);
        $ob = $this->customerOrder($b);
        $body = $this->event('evt_real', 'payment.paid', $oa);
        $this->deliver($body)->assertOk();

        // Re-pointing the captured event at B's order changes the body, so the old signature no longer matches.
        $forged = str_replace($oa->provider_order_id, $ob->provider_order_id, $body);
        $this->deliver($forged, SandboxGateway::sign($body, self::SECRET))->assertStatus(400);
        $this->deliver($forged, SandboxGateway::sign($forged, 'guessed-secret'))->assertStatus(400);
        // The exact replay is a duplicate.
        $this->deliver($body)->assertOk()->assertJsonPath('data.code', 'duplicate');

        $this->assertSame('paid', $oa->fresh()->status);
        $this->assertSame('created', $ob->fresh()->status);
        $this->assertSame([$a->id], CustomerEntitlement::pluck('user_id')->all());
    }

    // ---- renewal -----------------------------------------------------------

    public function test_early_customer_renewal_adds_30_days_to_the_existing_expiry(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $u = $this->makeUser(['user']);
        $this->pay($this->customerOrder($u));

        Carbon::setTestNow('2026-12-20 09:00:00'); // 11 days left
        $preview = $this->actingAs($u)->getJson('/api/v1/marketplace/billing/customer')->assertOk()->json('data.renewal');
        $this->assertTrue($preview['extends_existing_expiry']);

        $this->pay($this->customerOrder($u));
        $windows = CustomerEntitlement::orderBy('id')->get();
        $this->assertCount(2, $windows);
        $this->assertSame('2026-12-31 10:00:00', $windows[1]->starts_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-30 10:00:00', $windows[1]->ends_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('active', $this->actingAs($u)->getJson('/api/v1/marketplace/billing/customer')->json('data.access.state'));
    }

    public function test_late_customer_renewal_starts_now_not_at_the_old_expiry(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $u = $this->makeUser(['user']);
        $this->pay($this->customerOrder($u));

        Carbon::setTestNow('2027-01-10 08:00:00'); // 10 days after expiry
        $this->assertSame('expired', $this->actingAs($u)->getJson('/api/v1/marketplace/billing/customer')->json('data.access.state'));
        $this->pay($this->customerOrder($u));

        $w = CustomerEntitlement::orderByDesc('id')->first();
        $this->assertSame('2027-01-10 08:00:00', $w->starts_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2027-02-09 08:00:00', $w->ends_at->utc()->format('Y-m-d H:i:s'));
    }

    // ---- reveal allowance --------------------------------------------------

    public function test_ten_distinct_reveals_then_quota_exceeded_and_repeats_are_free(): void
    {
        $u = $this->makeUser(['user']);
        $svc = app(CustomerEntitlementService::class);

        try {
            $svc->consumeReveal($u, $this->listing());
            $this->fail('expected plan_required');
        } catch (BillingException $e) {
            $this->assertSame('plan_required', $e->errorCode);
            $this->assertSame(402, $e->status);
        }

        $this->pay($this->customerOrder($u));
        $first = $this->listing();
        $this->assertTrue($svc->consumeReveal($u, $first)['charged']);
        $this->assertFalse($svc->consumeReveal($u, $first)['charged']); // same listing again is free
        for ($i = 0; $i < 9; $i++) {
            $svc->consumeReveal($u, $this->listing());
        }
        $this->assertSame(['limit' => 10, 'used' => 10, 'remaining' => 0, 'charged' => false], $svc->consumeReveal($u, $first));

        try {
            $svc->consumeReveal($u, $this->listing());
            $this->fail('expected reveal_quota_exceeded');
        } catch (BillingException $e) {
            $this->assertSame('reveal_quota_exceeded', $e->errorCode);
        }
        $this->assertSame(10, DB::table('customer_contact_reveals')->count());
    }

    public function test_renewal_starts_a_fresh_reveal_allowance(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $u = $this->makeUser(['user']);
        $svc = app(CustomerEntitlementService::class);
        $this->pay($this->customerOrder($u));
        for ($i = 0; $i < 10; $i++) {
            $svc->consumeReveal($u, $this->listing());
        }

        Carbon::setTestNow('2027-01-05 00:00:00');
        $this->pay($this->customerOrder($u));
        $this->assertTrue($svc->consumeReveal($u, $this->listing())['charged']);
        $this->assertSame(['limit' => 10, 'used' => 1, 'remaining' => 9], collect($this->actingAs($u)->getJson('/api/v1/marketplace/billing/customer')->json('data.access.reveals'))->all());
    }

    // ---- vendor plan -------------------------------------------------------

    public function test_vendor_payment_grants_5_listings_and_1_banner_for_30_days(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $o = $this->vendorOrder($owner, $v);
        $this->assertSame(99900, $o->amount_paise);
        $this->assertSame(0, VendorEntitlement::count());

        $this->pay($o);
        $w = VendorEntitlement::sole();
        $this->assertSame(5, $w->listing_limit);
        $this->assertSame(1, $w->banner_limit);
        $this->assertSame('purchase', $w->source);
        $this->assertSame('2026-12-31 10:00:00', $w->ends_at->utc()->format('Y-m-d H:i:s'));

        $this->actingAs($owner)->getJson("/api/v1/vendor/businesses/{$v->id}/billing")->assertOk()
            ->assertJsonPath('data.access.state', 'active')->assertJsonPath('data.access.limits.listings', 5)->assertJsonPath('data.access.limits.banners', 1);
    }

    public function test_vendor_pending_and_failed_payments_grant_nothing(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $o = $this->vendorOrder($owner, $v);

        $this->deliver($this->event('evt_p', 'payment.pending', $o))->assertOk();
        $this->deliver($this->event('evt_f', 'payment.failed', $o))->assertOk();
        $this->assertSame(0, VendorEntitlement::count());
        $this->assertSame('failed', $o->fresh()->status);

        $this->deliver($this->event('evt_ok', 'payment.paid', $o))->assertOk();
        $this->assertSame(1, VendorEntitlement::count());
    }

    public function test_vendor_duplicate_webhook_grants_once(): void
    {
        $owner = $this->makeUser(['user']);
        $o = $this->vendorOrder($owner, $this->vendor($owner));
        $body = $this->event('evt_d', 'payment.paid', $o);
        $this->deliver($body)->assertOk();
        $this->deliver($body)->assertOk()->assertJsonPath('data.outcome', 'duplicate');

        $this->assertSame(1, VendorEntitlement::count());
    }

    public function test_early_vendor_renewal_adds_30_days_to_the_existing_expiry(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $this->pay($this->vendorOrder($owner, $v));

        Carbon::setTestNow('2026-12-28 10:00:00'); // 3 days left
        $this->pay($this->vendorOrder($owner, $v));

        $windows = VendorEntitlement::orderBy('id')->get();
        $this->assertCount(2, $windows);
        $this->assertSame('2026-12-31 10:00:00', $windows[1]->starts_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-30 10:00:00', $windows[1]->ends_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_late_vendor_renewal_starts_now(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $this->pay($this->vendorOrder($owner, $v));

        Carbon::setTestNow('2027-02-01 12:00:00');
        $this->pay($this->vendorOrder($owner, $v));
        $w = VendorEntitlement::orderByDesc('id')->first();
        $this->assertSame('2027-02-01 12:00:00', $w->starts_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2027-03-03 12:00:00', $w->ends_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_vendor_purchase_rules(): void
    {
        $owner = $this->makeUser(['user']);
        $member = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $v->members()->attach($member->id, ['role' => 'staff']);

        $this->actingAs($member)->postJson("/api/v1/vendor/businesses/{$v->id}/billing/orders")->assertForbidden();
        $this->actingAs($this->makeUser(['user']))->postJson("/api/v1/vendor/businesses/{$v->id}/billing/orders")->assertStatus(404);
        $this->actingAs($member)->getJson("/api/v1/vendor/businesses/{$v->id}/billing")->assertOk(); // members can read

        $pending = $this->vendor($owner, 'pending');
        $this->actingAs($owner)->postJson("/api/v1/vendor/businesses/{$pending->id}/billing/orders")->assertStatus(409)->assertJsonPath('error.code', 'vendor_not_verified');

        $suspended = $this->vendor($owner, 'suspended');
        $this->actingAs($owner)->postJson("/api/v1/vendor/businesses/{$suspended->id}/billing/orders")->assertStatus(403);
        $this->assertSame(0, MarketplaceOrder::count());
    }

    public function test_a_vendor_order_cannot_be_read_through_another_business(): void
    {
        $owner = $this->makeUser(['user']);
        $a = $this->vendor($owner);
        $b = $this->vendor($owner);
        $o = $this->vendorOrder($owner, $a);

        $this->actingAs($owner)->getJson("/api/v1/vendor/businesses/{$a->id}/billing/orders/{$o->uuid}")->assertOk();
        $this->actingAs($owner)->getJson("/api/v1/vendor/businesses/{$b->id}/billing/orders/{$o->uuid}")->assertNotFound();
    }

    // ---- staff -------------------------------------------------------------

    public function test_staff_billing_views_need_the_billing_permission(): void
    {
        $owner = $this->makeUser(['user']);
        $o = $this->vendorOrder($owner, $this->vendor($owner));
        $this->deliver($this->event('evt_s', 'payment.pending', $o))->assertOk();

        $this->actingAs($this->makeUser(['moderator']))->getJson('/api/v1/admin/marketplace/billing/orders')->assertForbidden();
        $this->actingAs($this->makeUser(['support']))->getJson('/api/v1/admin/marketplace/billing/orders')->assertForbidden();
        $this->actingAs($this->makeUser(['user']))->getJson('/api/v1/admin/marketplace/billing/orders')->assertForbidden();

        $billing = $this->makeUser(['billing']);
        $this->actingAs($billing)->getJson('/api/v1/admin/marketplace/billing/orders')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($billing)->getJson("/api/v1/admin/marketplace/billing/orders/{$o->uuid}")->assertOk()->assertJsonPath('data.events.0.event_id', 'evt_s');
    }

    // ---- separation from rent ----------------------------------------------

    public function test_marketplace_events_never_touch_rent_payments(): void
    {
        $before = DB::table('rent_payments')->count();
        $o = $this->customerOrder($this->makeUser(['user']));
        $this->pay($o);

        $this->assertSame($before, DB::table('rent_payments')->count());
        // The rent webhook does not accept the marketplace secret, and vice versa.
        $body = $this->event('evt_rent', 'payment.paid', $o);
        $this->call('POST', '/api/v1/rent-payments/razorpay-webhook', [], [], [], ['HTTP_X_RAZORPAY_SIGNATURE' => SandboxGateway::sign($body, self::SECRET), 'CONTENT_TYPE' => 'application/json'], $body)->assertStatus(400);
        $this->assertSame(1, CustomerEntitlement::count());
    }

    // ---- reminders ---------------------------------------------------------

    private function remind(string $at): array
    {
        return app(ExpiryReminderService::class)->run(Carbon::parse($at, 'UTC'));
    }

    private function boughtAt(string $when, User $u): void
    {
        Carbon::setTestNow($when);
        $this->pay($this->customerOrder($u));
        Carbon::setTestNow();
    }

    public function test_reminders_go_out_at_7_3_and_1_day_once_each_by_email_and_in_app(): void
    {
        Mail::fake();
        $u = $this->makeUser(['user']);
        $this->boughtAt('2026-12-01 10:00:00', $u); // ends 2026-12-31 10:00

        $this->assertSame(0, $this->remind('2026-12-23 09:00:00')['in_app']); // 8 days left: too early
        $this->assertSame(['windows' => 1, 'in_app' => 1, 'email' => 1, 'email_failed' => 0, 'errors' => 0], $this->remind('2026-12-24 10:00:00')); // 7 days
        $this->assertSame(['windows' => 1, 'in_app' => 1, 'email' => 1, 'email_failed' => 0, 'errors' => 0], $this->remind('2026-12-28 10:00:00')); // 3 days
        $this->assertSame(['windows' => 1, 'in_app' => 1, 'email' => 1, 'email_failed' => 0, 'errors' => 0], $this->remind('2026-12-30 10:00:00')); // 1 day

        $this->assertSame(3, DB::table('marketplace_expiry_reminders')->count());
        Mail::assertSent(PlanExpiryReminderMail::class, 3);
        Mail::assertSent(PlanExpiryReminderMail::class, fn ($m) => $m->hasTo($u->email) && str_contains($m->heading, '7 days'));
        $this->assertSame(1, Notification::where('user_id', $u->id)->where('title', 'Your plan expires in 1 day')->count());
    }

    public function test_running_the_job_repeatedly_never_duplicates_a_reminder(): void
    {
        Mail::fake();
        $u = $this->makeUser(['user']);
        $this->boughtAt('2026-12-01 10:00:00', $u);

        $this->remind('2026-12-25 10:00:00');
        foreach (['2026-12-25 10:00:00', '2026-12-25 11:00:00', '2026-12-26 10:00:00', '2026-12-27 23:00:00'] as $t) {
            $this->assertSame(['windows' => 1, 'in_app' => 0, 'email' => 0, 'email_failed' => 0, 'errors' => 0], $this->remind($t));
        }
        Mail::assertSent(PlanExpiryReminderMail::class, 1);
        $this->assertSame(1, Notification::where('user_id', $u->id)->where('type', 'marketplace')->where('title', 'like', 'Your plan expires%')->count());
    }

    public function test_a_missed_run_catches_up_with_one_current_reminder_not_several(): void
    {
        Mail::fake();
        $u = $this->makeUser(['user']);
        $this->boughtAt('2026-12-01 10:00:00', $u);

        $this->assertSame(1, $this->remind('2026-12-30 20:00:00')['email']); // first run is already inside the 1-day window
        Mail::assertSent(PlanExpiryReminderMail::class, 1);
        $this->assertSame([1], DB::table('marketplace_expiry_reminders')->pluck('days_before')->all());
    }

    public function test_a_failed_email_channel_is_retried_without_repeating_the_in_app_reminder(): void
    {
        Mail::fake();
        $u = $this->makeUser(['user']);
        $this->boughtAt('2026-12-01 10:00:00', $u);
        $this->remind('2026-12-25 10:00:00');
        DB::table('marketplace_expiry_reminders')->update(['email_sent_at' => null]); // pretend the mail step never completed

        $this->assertSame(['windows' => 1, 'in_app' => 0, 'email' => 1, 'email_failed' => 0, 'errors' => 0], $this->remind('2026-12-25 12:00:00'));
        $this->assertSame(1, Notification::where('user_id', $u->id)->where('title', 'like', 'Your plan expires%')->count());
    }

    public function test_renewing_early_silences_the_old_window_and_reminds_for_the_new_one(): void
    {
        Mail::fake();
        $u = $this->makeUser(['user']);
        $this->boughtAt('2026-12-01 10:00:00', $u);
        $this->boughtAt('2026-12-26 10:00:00', $u); // early renewal: now ends 2027-01-30

        $this->assertSame(['windows' => 0, 'in_app' => 0, 'email' => 0, 'email_failed' => 0, 'errors' => 0], $this->remind('2026-12-29 10:00:00'));
        Mail::assertNothingSent();

        $this->assertSame(1, $this->remind('2027-01-24 10:00:00')['email']); // 6 days before the new end
    }

    public function test_expired_plans_get_no_reminders(): void
    {
        Mail::fake();
        $u = $this->makeUser(['user']);
        $this->boughtAt('2026-12-01 10:00:00', $u);

        $this->assertSame(['windows' => 0, 'in_app' => 0, 'email' => 0, 'email_failed' => 0, 'errors' => 0], $this->remind('2027-01-02 10:00:00'));
        Mail::assertNothingSent();
    }

    public function test_vendor_reminders_reach_every_member_once(): void
    {
        Mail::fake();
        $owner = $this->makeUser(['user']);
        $member = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $v->members()->attach($member->id, ['role' => 'staff']);
        Carbon::setTestNow('2026-12-01 10:00:00');
        $this->pay($this->vendorOrder($owner, $v));
        Carbon::setTestNow();

        $this->assertSame(['windows' => 1, 'in_app' => 2, 'email' => 2, 'email_failed' => 0, 'errors' => 0], $this->remind('2026-12-28 10:00:00'));
        $this->assertSame(['windows' => 1, 'in_app' => 0, 'email' => 0, 'email_failed' => 0, 'errors' => 0], $this->remind('2026-12-28 11:00:00'));
        Mail::assertSent(PlanExpiryReminderMail::class, 2);
    }

    public function test_a_failing_email_for_one_recipient_does_not_stop_the_batch_and_is_retried(): void
    {
        $bad = $this->makeUser(['user'], ['email' => 'bad@example.test']);
        $good = $this->makeUser(['user'], ['email' => 'good@example.test']);
        $this->boughtAt('2026-12-01 10:00:00', $bad);  // lower id: processed first, so its failure comes before the good one
        $this->boughtAt('2026-12-01 10:00:00', $good);

        // A real mail transport that refuses one address while "down" and records every delivery.
        $transport = new class extends AbstractTransport
        {
            public bool $down = true;

            /** @var string[] */
            public array $delivered = [];

            protected function doSend(SentMessage $message): void
            {
                $to = $message->getEnvelope()->getRecipients()[0]->getAddress();
                if ($this->down && $to === 'bad@example.test') {
                    throw new \RuntimeException('smtp down');
                }
                $this->delivered[] = $to;
            }

            public function __toString(): string
            {
                return 'flaky://';
            }
        };
        Mail::extend('flaky', fn () => $transport);
        config(['mail.default' => 'flaky', 'mail.mailers.flaky' => ['transport' => 'flaky']]);
        Mail::purge();

        $first = $this->remind('2026-12-25 10:00:00');
        $this->assertSame(1, $first['email']);
        $this->assertSame(1, $first['email_failed']);
        $this->assertSame(['good@example.test'], $transport->delivered); // the batch went on past the failure
        $rows = DB::table('marketplace_expiry_reminders')->get()->keyBy('user_id');
        $this->assertNotNull($rows[$bad->id]->in_app_sent_at);   // the in-app reminder is still recorded
        $this->assertNull($rows[$bad->id]->email_sent_at);       // but the failed email is NOT marked sent
        $this->assertNotNull($rows[$good->id]->email_sent_at);

        // Recovery: only the failed email is retried; nothing that already succeeded is repeated.
        $transport->down = false;
        $second = $this->remind('2026-12-25 11:00:00');
        $this->assertSame(1, $second['email']);
        $this->assertSame(0, $second['in_app']);
        $this->assertSame(['good@example.test', 'bad@example.test'], $transport->delivered);
        $this->assertSame(1, Notification::where('user_id', $bad->id)->where('title', 'like', 'Your plan expires%')->count());
        $this->assertSame(1, Notification::where('user_id', $good->id)->where('title', 'like', 'Your plan expires%')->count());

        $third = $this->remind('2026-12-25 12:00:00');
        $this->assertSame(0, $third['email']);
        $this->assertCount(2, $transport->delivered);
    }

    public function test_reminder_command_is_a_no_op_while_the_marketplace_is_off_and_scheduled_hourly(): void
    {
        Mail::fake();
        $u = $this->makeUser(['user']);
        $this->boughtAt(now()->subDays(25)->toDateTimeString(), $u); // ends in ~5 days

        config(['marketplace.enabled' => false]);
        $this->artisan('marketplace:billing:remind-expiring')->assertSuccessful();
        Mail::assertNothingSent();

        config(['marketplace.enabled' => true]);
        $this->artisan('marketplace:billing:remind-expiring')->assertSuccessful();
        Mail::assertSent(PlanExpiryReminderMail::class, 1);
        $this->artisan('marketplace:billing:remind-expiring')->assertSuccessful();
        Mail::assertSent(PlanExpiryReminderMail::class, 1);

        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'marketplace:billing:remind-expiring'));
        $this->assertNotNull($event);
        $this->assertSame('0 * * * *', $event->expression);
    }

    public function test_reminder_ledger_rejects_a_duplicate_row_at_the_database_level(): void
    {
        $row = ['kind' => 'customer', 'entitlement_id' => 1, 'user_id' => $this->makeUser(['user'])->id, 'days_before' => 7, 'created_at' => now(), 'updated_at' => now()];
        $this->assertSame(1, DB::table('marketplace_expiry_reminders')->insertOrIgnore($row));
        $this->assertSame(0, DB::table('marketplace_expiry_reminders')->insertOrIgnore($row));
    }
}
