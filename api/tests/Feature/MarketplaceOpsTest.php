<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CatalogCategory;
use App\Models\City;
use App\Models\Locality;
use App\Models\MarketplaceOrder;
use App\Models\MarketplacePaymentEvent;
use App\Models\Vendor;
use App\Services\Marketplace\Billing\SandboxGateway;
use Database\Seeders\MarketplaceCategorySeeder;
use Illuminate\Support\Facades\Artisan;

/** Slice 5 — staging safeguards: preflight, reconciliation, launch report, simulator and suspended-vendor payments. */
class MarketplaceOpsTest extends ApiTestCase
{
    private const SECRET = 'staging-secret-with-24-plus-chars';

    private Locality $domlur;

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.enabled' => true, 'marketplace.billing.webhook_secret' => self::SECRET, 'marketplace.billing.simulator' => false, 'marketplace.billing.live_checkout' => false]);
        $this->seed(MarketplaceCategorySeeder::class);
        $city = City::firstOrCreate(['slug' => 'bengaluru'], ['name' => 'Bengaluru', 'is_active' => true]);
        $this->domlur = Locality::firstOrCreate(['city_id' => $city->id, 'slug' => 'domlur'], ['name' => 'Domlur']);
    }

    private function vendor($owner, string $status = 'verified'): Vendor
    {
        $v = Vendor::create(['name' => 'Biz '.uniqid(), 'slug' => 'biz-'.uniqid(), 'category_id' => CatalogCategory::where('slug', 'pg-rentals')->value('id'),
            'city_id' => $this->domlur->city_id, 'locality_id' => $this->domlur->id, 'description' => 'A business', 'status' => $status, 'submitted_at' => now()->subHours(5)]);
        $v->members()->attach($owner->id, ['role' => 'owner']);

        return $v;
    }

    private function pay(MarketplaceOrder $o, string $id): void
    {
        $body = json_encode(['id' => $id, 'type' => 'payment.paid', 'created_at' => now()->timestamp,
            'data' => ['order_id' => $o->provider_order_id, 'payment_id' => 'pay_'.$id, 'amount' => $o->amount_paise, 'currency' => $o->currency]]);
        $this->call('POST', '/api/v1/marketplace/billing/webhooks/sandbox', [], [], [], ['HTTP_X_MARKETPLACE_SIGNATURE' => SandboxGateway::sign($body, self::SECRET),
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $body)->assertOk();
    }

    private function run_(string $cmd, array $args = []): array
    {
        $code = Artisan::call($cmd, $args);

        return [$code, Artisan::output()];
    }

    // ---- preflight ---------------------------------------------------------

    public function test_production_preflight_passes_with_everything_off_and_fails_if_any_flag_is_on(): void
    {
        config(['marketplace.enabled' => false, 'marketplace.billing.webhook_secret' => '', 'app.debug' => false]);
        [$code] = $this->run_('marketplace:preflight', ['target' => 'production']);
        $this->assertSame(0, $code);

        foreach (['marketplace.enabled', 'marketplace.billing.simulator', 'marketplace.billing.live_checkout'] as $flag) {
            config([$flag => true]);
            [$code, $out] = $this->run_('marketplace:preflight', ['target' => 'production']);
            $this->assertSame(1, $code, "$flag on must fail production preflight");
            $this->assertStringContainsString('FAIL', $out);
            config([$flag => false]);
        }
    }

    public function test_staging_preflight_requires_simulator_on_live_checkout_off_and_a_real_secret(): void
    {
        config(['marketplace.billing.simulator' => true, 'app.debug' => false, 'mail.default' => 'smtp']);
        config(['database.connections.'.config('database.default').'.database' => '/tmp/x.sqlite']);
        [$code, $out] = $this->run_('marketplace:preflight', ['target' => 'staging']);
        $this->assertSame(0, $code, $out);

        config(['marketplace.billing.live_checkout' => true]);
        $this->assertSame(1, $this->run_('marketplace:preflight', ['target' => 'staging'])[0]);
        config(['marketplace.billing.live_checkout' => false, 'marketplace.billing.webhook_secret' => 'short']);
        $this->assertSame(1, $this->run_('marketplace:preflight', ['target' => 'staging'])[0]);
    }

    public function test_production_launch_preflight_fails_until_a_live_gateway_exists(): void
    {
        config(['marketplace.billing.simulator' => false, 'app.debug' => false, 'mail.default' => 'smtp']);
        [$code, $out] = $this->run_('marketplace:preflight', ['target' => 'production', '--launch' => true]);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('live payment gateway', $out);
    }

    // ---- simulator ---------------------------------------------------------

    public function test_simulator_works_in_staging_but_is_404_in_a_production_environment_even_if_enabled(): void
    {
        config(['marketplace.billing.simulator' => true]);
        $user = $this->makeUser(['tenant']);
        $order = $this->actingAs($user)->postJson('/api/v1/marketplace/billing/customer/orders')->assertSuccessful()->json('data.id');
        $url = "/api/v1/marketplace/billing/orders/$order/sandbox-payment";

        $this->actingAs($user)->postJson($url, ['outcome' => 'paid'])->assertSuccessful();

        $order2 = $this->actingAs($this->makeUser(['tenant']))->postJson('/api/v1/marketplace/billing/customer/orders')->json('data.id');
        $payer = MarketplaceOrder::where('uuid', $order2)->first()->user;
        $this->app['env'] = 'production';
        $this->actingAs($payer)->postJson("/api/v1/marketplace/billing/orders/$order2/sandbox-payment", ['outcome' => 'paid'])->assertNotFound();
        $this->assertSame('created', MarketplaceOrder::where('uuid', $order2)->value('status'));
    }

    // ---- reconciliation ----------------------------------------------------

    public function test_reconcile_is_clean_after_a_normal_paid_order(): void
    {
        $owner = $this->makeUser(['tenant']);
        $o = MarketplaceOrder::where('uuid', $this->actingAs($owner)->postJson('/api/v1/marketplace/billing/customer/orders')->json('data.id'))->first();
        $this->pay($o, 'evt_ok');

        [$code, $out] = $this->run_('marketplace:billing:reconcile', ['--strict' => true, '--json' => true]);
        $this->assertSame(0, $code, $out);
        $json = json_decode($out, true);
        $this->assertSame(1, $json['totals']['paid_orders']);
        $this->assertSame(9900, $json['totals']['paid_amount_paise']);
        $this->assertSame([], $json['needs_attention']);
    }

    public function test_reconcile_flags_a_paid_order_with_no_access_and_stale_open_orders(): void
    {
        $u = $this->makeUser(['tenant']);
        $o = MarketplaceOrder::where('uuid', $this->actingAs($u)->postJson('/api/v1/marketplace/billing/customer/orders')->json('data.id'))->first();
        $o->forceFill(['status' => 'paid', 'paid_at' => now()])->save(); // paid but never fulfilled
        $stale = MarketplaceOrder::where('uuid', $this->actingAs($this->makeUser(['tenant']))->postJson('/api/v1/marketplace/billing/customer/orders')->json('data.id'))->first();
        $stale->forceFill(['created_at' => now()->subDays(3)])->save();

        [$code, $out] = $this->run_('marketplace:billing:reconcile', ['--strict' => true, '--json' => true]);
        $json = json_decode($out, true);
        $this->assertSame(1, $code);
        $this->assertContains('paid_without_access', $json['needs_attention']);
        $this->assertContains('stale_open_orders', $json['needs_attention']);
    }

    public function test_reconcile_lists_duplicate_payment_refund_candidates_and_rejected_events_without_changing_anything(): void
    {
        $u = $this->makeUser(['tenant']);
        $o = MarketplaceOrder::where('uuid', $this->actingAs($u)->postJson('/api/v1/marketplace/billing/customer/orders')->json('data.id'))->first();
        $this->pay($o, 'evt_first');
        $this->pay($o, 'evt_second_payment_for_same_order'); // a second distinct payment for an already-paid order
        MarketplacePaymentEvent::create(['provider' => 'sandbox', 'event_id' => 'evt_bad', 'type' => 'payment.paid', 'status' => 'rejected', 'payload' => [], 'received_at' => now()]);
        $before = [MarketplaceOrder::count(), MarketplacePaymentEvent::count(), AuditLog::count()];

        $json = json_decode($this->run_('marketplace:billing:reconcile', ['--json' => true])[1], true);

        $this->assertSame(['evt_bad'], $json['issues']['rejected_payment_events']);
        $this->assertCount(1, $json['issues']['refund_candidates_duplicate_payment']);
        $this->assertStringContainsString('pay_evt_second_payment_for_same_order', $json['issues']['refund_candidates_duplicate_payment'][0]);
        $this->assertSame($before, [MarketplaceOrder::count(), MarketplacePaymentEvent::count(), AuditLog::count()], 'reconcile is read-only');
    }

    // ---- payment after suspension -----------------------------------------

    public function test_payment_that_clears_after_the_vendor_is_suspended_is_recorded_flagged_and_does_not_publish_anything(): void
    {
        $owner = $this->makeUser(['tenant']);
        $v = $this->vendor($owner);
        $o = MarketplaceOrder::where('uuid', $this->actingAs($owner)->postJson("/api/v1/vendor/businesses/{$v->id}/billing/orders")->json('data.id'))->first();
        $v->update(['status' => Vendor::SUSPENDED, 'suspended_at' => now()]);

        $this->pay($o, 'evt_late');

        $this->assertSame('paid', $o->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'marketplace.payment_while_not_verified', 'auditable_id' => $o->id]);
        $this->assertFalse($v->fresh()->isVerified(), 'payment must not reinstate a suspended business');
        $json = json_decode($this->run_('marketplace:billing:reconcile', ['--json' => true])[1], true);
        $this->assertContains('paid_while_business_not_verified', $json['needs_attention']);
    }

    // ---- launch report -----------------------------------------------------

    public function test_launch_report_prints_plans_quotas_and_category_fields(): void
    {
        [$code, $out] = $this->run_('marketplace:launch-report');
        $this->assertSame(0, $code);
        $this->assertStringContainsString('Customer plan', $out);
        $this->assertStringContainsString('10 distinct contact reveals', $out);
        $this->assertStringContainsString('5 active listings + 1 active banner', $out);
        $this->assertStringContainsString('pg-rentals', $out);
    }

    // ---- staging seeder ----------------------------------------------------

    public function test_staging_seeder_refuses_without_a_strong_password_and_replaces_demo_passwords_when_given_one(): void
    {
        putenv('STAGING_DEMO_PASSWORD=short');
        $this->seed(\Database\Seeders\MarketplaceStagingSeeder::class);
        $this->assertDatabaseMissing('users', ['email' => 'customer.nopass@domlur.test']);

        putenv('STAGING_DEMO_PASSWORD=a-long-staging-password-123');
        $_ENV['STAGING_DEMO_PASSWORD'] = 'a-long-staging-password-123';
        $this->seed(\Database\Seeders\MarketplaceStagingSeeder::class);
        putenv('STAGING_DEMO_PASSWORD');
        unset($_ENV['STAGING_DEMO_PASSWORD']);

        $u = \App\Models\User::where('email', 'mod.demo@domlur.test')->first();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('a-long-staging-password-123', $u->password));
        $this->assertFalse(\Illuminate\Support\Facades\Hash::check(\Database\Seeders\MarketplaceDemoSeeder::STAFF_PASSWORD, $u->password));
        $this->assertDatabaseHas('users', ['email' => 'customer.nopass@domlur.test']);
    }

    public function test_staging_seeder_refuses_production(): void
    {
        $this->app['env'] = 'production';
        (new \Database\Seeders\MarketplaceStagingSeeder())->run();
        $this->assertDatabaseMissing('users', ['email' => 'mod.demo@domlur.test']);
    }
}
