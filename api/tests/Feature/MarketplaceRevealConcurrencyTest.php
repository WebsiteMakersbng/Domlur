<?php

namespace Tests\Feature;

use App\Models\CatalogCategory;
use App\Models\City;
use App\Models\CustomerEntitlement;
use App\Models\Locality;
use App\Models\CatalogListing;
use App\Models\CustomerContactReveal;
use App\Models\MarketplacePlan;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorEntitlement;
use Database\Seeders\MarketplaceCategorySeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Real concurrency check for the contact-reveal allowance: two separate PHP processes ask for the LAST remaining unlock at the
 * same instant against ONE disposable MySQL/MariaDB database. Exactly one may win; the allowance can never be exceeded.
 *
 * Same opt-in, safety rules and environment variables as MarketplaceQuotaConcurrencyTest (see its header): skipped
 * unless CONCURRENCY_DB_* points at a disposable database, whose name must contain "test", "tmp" or "disposable".
 */
class MarketplaceRevealConcurrencyTest extends TestCase
{
    private const ROUNDS = 5;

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
            'MARKETPLACE_ENABLED' => 'true',
        ];

        config([
            'database.connections.concurrency' => ['driver' => $driver, 'host' => $this->dbEnv['DB_HOST'], 'port' => $this->dbEnv['DB_PORT'], 'database' => $database,
                'username' => $this->dbEnv['DB_USERNAME'], 'password' => $this->dbEnv['DB_PASSWORD'], 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci',
                'prefix' => '', 'strict' => true, 'engine' => 'InnoDB'],
            'database.default' => 'concurrency', 'cache.default' => 'database', 'marketplace.enabled' => true,
        ]);
        DB::purge('concurrency');

        Artisan::call('migrate:fresh', ['--database' => 'concurrency', '--force' => true]);
        $this->seed(MarketplaceCategorySeeder::class);
    }

    public function test_two_simultaneous_reveals_for_the_last_unlock_leave_one_winner(): void
    {
        for ($round = 1; $round <= self::ROUNDS; $round++) {
            [$user, $window] = $this->customerWithUnlocks(9);
            $a = $this->listing();
            $b = $this->listing();

            $res = $this->race([$a->slug, $user->id], [$b->slug, $user->id]);

            $statuses = array_column($res, 'status');
            sort($statuses);
            $this->assertSame([200, 402], $statuses, "round $round: one unlock wins, one is refused (".json_encode($res).')');
            $this->assertSame(10, CustomerContactReveal::where('customer_entitlement_id', $window->id)->count(), "round $round: never more than 10");
            $loser = $res[0]['status'] === 402 ? $res[0] : $res[1];
            $this->assertSame('reveal_quota_exceeded', $loser['code']);
        }
    }

    public function test_two_simultaneous_reveals_of_the_same_listing_charge_once(): void
    {
        for ($round = 1; $round <= self::ROUNDS; $round++) {
            [$user, $window] = $this->customerWithUnlocks(9);
            $l = $this->listing();

            $res = $this->race([$l->slug, $user->id], [$l->slug, $user->id]);

            $this->assertSame([200, 200], array_column($res, 'status'), "round $round: both see the contact (".json_encode($res).')');
            $this->assertSame(10, CustomerContactReveal::where('customer_entitlement_id', $window->id)->count(), "round $round: charged once");
            $charged = array_column($res, 'charged');
            sort($charged);
            $this->assertSame([false, true], $charged, "round $round: exactly one request was charged");
        }
    }

    public function test_simultaneous_reveals_of_different_listings_with_room_for_both_charge_both(): void
    {
        [$user, $window] = $this->customerWithUnlocks(5);
        $res = $this->race([$this->listing()->slug, $user->id], [$this->listing()->slug, $user->id]);

        $this->assertSame([200, 200], array_column($res, 'status'));
        $this->assertSame(7, CustomerContactReveal::where('customer_entitlement_id', $window->id)->count());
    }

    // ---- harness -------------------------------------------------------------

    /** @return array{0: User, 1: CustomerEntitlement} a customer with an active pass that already has $n unlocks */
    private function customerWithUnlocks(int $n): array
    {
        $user = User::create(['name' => 'Cust', 'phone' => '97'.random_int(10000000, 99999999), 'email' => 'c'.uniqid().'@example.test', 'status' => 'active']);
        $plan = MarketplacePlan::where('code', 'customer_30d')->firstOrFail();
        $window = CustomerEntitlement::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(29), 'status' => 'active', 'source' => 'test', 'reveal_limit' => 10]);
        for ($i = 0; $i < $n; $i++) {
            CustomerContactReveal::create(['customer_entitlement_id' => $window->id, 'user_id' => $user->id, 'catalog_listing_id' => $this->listing()->id, 'revealed_at' => now()]);
        }

        return [$user, $window];
    }

    private function listing(): CatalogListing
    {
        $city = City::firstOrCreate(['slug' => 'bengaluru'], ['name' => 'Bengaluru', 'is_active' => true]);
        $loc = Locality::firstOrCreate(['city_id' => $city->id, 'slug' => 'domlur'], ['name' => 'Domlur']);
        $owner = User::create(['name' => 'Owner', 'phone' => '96'.random_int(10000000, 99999999), 'email' => 'o'.uniqid().'@example.test', 'status' => 'active']);
        $v = Vendor::create([
            'name' => 'Biz '.uniqid(), 'slug' => 'biz-'.uniqid(), 'category_id' => CatalogCategory::where('slug', 'pg-rentals')->value('id'),
            'city_id' => $city->id, 'locality_id' => $loc->id, 'status' => 'verified', 'submitted_at' => now()->subHours(5),
        ]);
        $v->members()->attach($owner->id, ['role' => 'owner']);
        $v->contact()->create(['phone' => '9811122233', 'email' => 'private@biz.example', 'consent_at' => now()]);
        VendorEntitlement::create(['vendor_id' => $v->id, 'status' => 'active', 'source' => 'test', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(29), 'listing_limit' => 5, 'banner_limit' => 1]);

        return CatalogListing::create([
            'vendor_id' => $v->id, 'category_id' => $v->category_id, 'city_id' => $v->city_id, 'locality_id' => $v->locality_id,
            'title' => 'Race listing '.uniqid(), 'slug' => 'race-'.uniqid(), 'summary' => 'S', 'attributes' => ['sharing' => 'Single'],
            'status' => 'published', 'published_at' => now()->subDay(),
        ]);
    }

    /** @return array{0: array<string,mixed>, 1: array<string,mixed>} */
    private function race(array $first, array $second): array
    {
        $startAt = microtime(true) + 6.0;
        $script = base_path('tests/Support/concurrent_reveal.php');
        $procs = array_map(function (array $job) use ($script, $startAt) {
            $p = new Process([PHP_BINARY, $script, $job[0], (string) $job[1], sprintf('%.6F', $startAt)], base_path(), $this->dbEnv + ['PATH' => getenv('PATH') ?: '']);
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
}
