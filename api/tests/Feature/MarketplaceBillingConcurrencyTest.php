<?php

namespace Tests\Feature;

use App\Models\CatalogCategory;
use App\Models\City;
use App\Models\CustomerEntitlement;
use App\Models\Locality;
use App\Models\MarketplaceOrder;
use App\Models\MarketplacePaymentEvent;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorEntitlement;
use Database\Seeders\MarketplaceCategorySeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Real concurrency check for payment webhooks: two separate PHP processes deliver events for ONE order at the same
 * instant against ONE disposable MySQL/MariaDB database. Whatever the interleaving, exactly one access window exists.
 *
 * Same opt-in, safety rules and environment variables as MarketplaceQuotaConcurrencyTest (see its header): skipped
 * unless CONCURRENCY_DB_* points at a disposable database, whose name must contain "test", "tmp" or "disposable".
 */
class MarketplaceBillingConcurrencyTest extends TestCase
{
    private const ROUNDS = 5;

    private const SECRET = 'concurrency-secret';

    /** @var array<string,string> */
    private array $dbEnv = [];

    protected function setUp(): void
    {
        parent::setUp();

        $driver = env('CONCURRENCY_DB_CONNECTION');
        $database = env('CONCURRENCY_DB_DATABASE');
        if (! $driver || ! $database) {
            $this->markTestSkipped('Set CONCURRENCY_DB_CONNECTION and CONCURRENCY_DB_DATABASE to a disposable database to run this test.');
        }
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped("CONCURRENCY_DB_CONNECTION '$driver' is not supported: this test needs MySQL or MariaDB (InnoDB row locks).");
        }
        if (! preg_match('/test|tmp|disposable/i', $database)) {
            $this->fail('Refusing to wipe a database whose name does not contain "test", "tmp" or "disposable".');
        }

        $this->dbEnv = [
            'DB_CONNECTION' => $driver, 'DB_DATABASE' => $database,
            'DB_HOST' => env('CONCURRENCY_DB_HOST', '127.0.0.1'), 'DB_PORT' => env('CONCURRENCY_DB_PORT', '3306'),
            'DB_USERNAME' => env('CONCURRENCY_DB_USERNAME', 'root'), 'DB_PASSWORD' => env('CONCURRENCY_DB_PASSWORD', ''),
            'DB_URL' => '', 'CACHE_STORE' => 'database', 'SESSION_DRIVER' => 'array', 'APP_ENV' => 'testing',
            'MARKETPLACE_ENABLED' => 'true', 'MARKETPLACE_BILLING_WEBHOOK_SECRET' => self::SECRET,
        ];

        config([
            'database.connections.concurrency' => ['driver' => $driver, 'host' => $this->dbEnv['DB_HOST'], 'port' => $this->dbEnv['DB_PORT'], 'database' => $database,
                'username' => $this->dbEnv['DB_USERNAME'], 'password' => $this->dbEnv['DB_PASSWORD'], 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci',
                'prefix' => '', 'strict' => true, 'engine' => 'InnoDB'],
            'database.default' => 'concurrency', 'cache.default' => 'database', 'marketplace.enabled' => true,
            'marketplace.billing.webhook_secret' => self::SECRET,
        ]);
        DB::purge('concurrency');

        Artisan::call('migrate:fresh', ['--database' => 'concurrency', '--force' => true]);
        $this->seed(MarketplaceCategorySeeder::class);
    }

    public function test_the_same_customer_payment_event_delivered_twice_at_once_grants_one_window(): void
    {
        for ($round = 1; $round <= self::ROUNDS; $round++) {
            $order = $this->order('customer');
            $body = $this->event("evt_same_$round", $order, "pay_$round");

            $res = $this->race($body, $body);

            $this->assertSame(1, CustomerEntitlement::where('order_id', $order->id)->count(), "round $round: one window only (".json_encode($res).')');
            $this->assertSame(1, MarketplacePaymentEvent::where('event_id', "evt_same_$round")->count(), "round $round: the event is stored once");
            $outcomes = array_column($res, 'outcome');
            sort($outcomes);
            $this->assertSame(['duplicate', 'paid'], $outcomes, "round $round: one processes, the other sees a duplicate");
            $this->assertSame('paid', $order->fresh()->status);
        }
    }

    public function test_two_different_paid_events_for_one_vendor_order_grant_one_window(): void
    {
        for ($round = 1; $round <= self::ROUNDS; $round++) {
            $order = $this->order('vendor');

            $res = $this->race($this->event("evt_a_$round", $order, "pay_a_$round"), $this->event("evt_b_$round", $order, "pay_b_$round"));

            $this->assertSame(1, VendorEntitlement::where('order_id', $order->id)->count(), "round $round: one window only (".json_encode($res).')');
            $outcomes = array_column($res, 'outcome');
            sort($outcomes);
            $this->assertSame(['paid', 'second_payment_for_paid_order'], $outcomes, "round $round: the second payment is flagged, never granted");
        }
    }

    public function test_paid_and_failed_arriving_together_always_end_paid_with_one_window(): void
    {
        for ($round = 1; $round <= self::ROUNDS; $round++) {
            $order = $this->order('customer');
            $failed = json_encode(['id' => "evt_f_$round", 'type' => 'payment.failed', 'created_at' => time(), 'data' => ['order_id' => $order->provider_order_id, 'failure_code' => 'declined']]);

            $this->race($this->event("evt_p_$round", $order, "pay_p_$round"), $failed);

            $this->assertSame('paid', $order->fresh()->status, "round $round: paid is final whichever arrives first");
            $this->assertSame(1, CustomerEntitlement::where('order_id', $order->id)->count());
        }
    }

    public function test_a_double_click_checkout_started_twice_at_once_creates_one_open_order(): void
    {
        for ($round = 1; $round <= self::ROUNDS; $round++) {
            $user = User::create(['name' => 'Clicker', 'phone' => '96'.random_int(10000000, 99999999), 'email' => 'click'.uniqid().'@example.test', 'status' => 'active']);
            $startAt = microtime(true) + 6.0;
            $script = base_path('tests/Support/concurrent_checkout.php');
            $procs = array_map(function () use ($script, $startAt, $user) {
                $p = new Process([PHP_BINARY, $script, (string) $user->id, sprintf('%.6F', $startAt)], base_path(), $this->dbEnv + ['PATH' => getenv('PATH') ?: '']);
                $p->setTimeout(60);
                $p->start();

                return $p;
            }, [1, 2]);

            $ids = [];
            foreach ($procs as $p) {
                $p->wait();
                $decoded = json_decode(strrchr("\n".trim($p->getOutput()), "\n") ?: '', true);
                $this->assertNotNull($decoded, 'worker produced no result. stdout: '.$p->getOutput().' stderr: '.$p->getErrorOutput());
                $this->assertContains($decoded['status'], [200, 201], "round $round: both clicks get a usable order");
                $ids[] = $decoded['id'];
            }

            $this->assertSame(1, MarketplaceOrder::where('user_id', $user->id)->count(), "round $round: exactly one order exists");
            $this->assertSame($ids[0], $ids[1], "round $round: both clicks were handed the same order");
        }
    }

    // ---- harness -------------------------------------------------------------

    private function event(string $id, MarketplaceOrder $o, string $paymentId): string
    {
        return json_encode(['id' => $id, 'type' => 'payment.paid', 'created_at' => time(), 'data' => [
            'order_id' => $o->provider_order_id, 'payment_id' => $paymentId, 'amount' => $o->amount_paise, 'currency' => $o->currency,
        ]]);
    }

    /** @return array{0: array{status:int,outcome:?string}, 1: array{status:int,outcome:?string}} */
    private function race(string $first, string $second): array
    {
        $startAt = microtime(true) + 6.0;
        $script = base_path('tests/Support/concurrent_webhook.php');
        $procs = array_map(function (string $body) use ($script, $startAt) {
            $p = new Process([PHP_BINARY, $script, base64_encode($body), sprintf('%.6F', $startAt)], base_path(), $this->dbEnv + ['PATH' => getenv('PATH') ?: '']);
            $p->setTimeout(60);
            $p->start();

            return $p;
        }, [$first, $second]);

        $out = [];
        foreach ($procs as $p) {
            $p->wait();
            $decoded = json_decode(strrchr("\n".trim($p->getOutput()), "\n") ?: '', true);
            $this->assertNotNull($decoded, 'worker produced no result. stdout: '.$p->getOutput().' stderr: '.$p->getErrorOutput());
            $out[] = $decoded;
        }

        return $out;
    }

    private function order(string $audience): MarketplaceOrder
    {
        $city = City::firstOrCreate(['slug' => 'bengaluru'], ['name' => 'Bengaluru', 'is_active' => true]);
        $loc = Locality::firstOrCreate(['city_id' => $city->id, 'slug' => 'domlur'], ['name' => 'Domlur']);
        $user = User::create(['name' => 'Payer', 'phone' => '97'.random_int(10000000, 99999999), 'email' => 'pay'.uniqid().'@example.test', 'status' => 'active']);
        $vendor = null;
        if ($audience === 'vendor') {
            $vendor = Vendor::create([
                'name' => 'Biz '.uniqid(), 'slug' => 'biz-'.uniqid(), 'category_id' => CatalogCategory::where('slug', 'pg-rentals')->value('id'),
                'city_id' => $city->id, 'locality_id' => $loc->id, 'status' => 'verified', 'submitted_at' => now()->subHours(5),
            ]);
            $vendor->members()->attach($user->id, ['role' => 'owner']);
        }
        $plan = \App\Models\MarketplacePlan::where('audience', $audience)->firstOrFail();

        return MarketplaceOrder::create([
            'plan_id' => $plan->id, 'audience' => $audience, 'user_id' => $user->id, 'vendor_id' => $vendor?->id, 'amount_paise' => $plan->price_paise,
            'currency' => $plan->currency, 'status' => 'created', 'provider' => 'sandbox', 'provider_order_id' => 'sbx_order_'.uniqid(),
        ]);
    }
}
