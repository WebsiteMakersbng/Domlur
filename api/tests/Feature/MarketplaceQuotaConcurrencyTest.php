<?php

namespace Tests\Feature;

use App\Models\CatalogBanner;
use App\Models\CatalogCategory;
use App\Models\CatalogListing;
use App\Models\City;
use App\Models\Locality;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorEntitlement;
use Database\Seeders\MarketplaceCategorySeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Real concurrency check for the quota guard and the banner placement lock. It runs two separate PHP
 * processes against ONE disposable database, released at the same instant, and asserts that two
 * simultaneous approvals competing for one remaining slot leave exactly one item active.
 *
 * It is skipped unless a disposable database is configured. It DROPS AND RECREATES every table in that
 * database, so the database name must contain "test", "tmp" or "disposable".
 *
 *   CONCURRENCY_DB_CONNECTION=mysql CONCURRENCY_DB_HOST=127.0.0.1 CONCURRENCY_DB_PORT=3306 \
 *   CONCURRENCY_DB_DATABASE=domlur_concurrency_test CONCURRENCY_DB_USERNAME=root CONCURRENCY_DB_PASSWORD=secret \
 *   php artisan test --filter=MarketplaceQuotaConcurrencyTest
 *
 * MySQL/MariaDB (InnoDB) only. SQLite cannot be used: parallel writers fail with "database is locked"
 * (deferred write-lock upgrades) before the quota logic is even reached, and it ignores lockForUpdate().
 * A passing run is the "quota concurrency verified on MySQL" launch check.
 */
class MarketplaceQuotaConcurrencyTest extends TestCase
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

        $this->dbEnv = array_filter([
            'DB_CONNECTION' => $driver,
            'DB_DATABASE' => $database,
            'DB_HOST' => env('CONCURRENCY_DB_HOST', '127.0.0.1'),
            'DB_PORT' => env('CONCURRENCY_DB_PORT', '3306'),
            'DB_USERNAME' => env('CONCURRENCY_DB_USERNAME', 'root'),
            'DB_PASSWORD' => env('CONCURRENCY_DB_PASSWORD', ''),
            'DB_URL' => '',
            // Workers must share the lock store and run with the marketplace on.
            'CACHE_STORE' => 'database',
            'SESSION_DRIVER' => 'array',
            'MARKETPLACE_ENABLED' => 'true',
            'APP_ENV' => 'testing',
        ], fn ($v) => $v !== null);

        $conn = ['driver' => $driver, 'host' => $this->dbEnv['DB_HOST'], 'port' => $this->dbEnv['DB_PORT'], 'database' => $database,
            'username' => $this->dbEnv['DB_USERNAME'], 'password' => $this->dbEnv['DB_PASSWORD'], 'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true, 'engine' => 'InnoDB'];

        config(['database.connections.concurrency' => $conn, 'database.default' => 'concurrency', 'cache.default' => 'database', 'marketplace.enabled' => true]);
        DB::purge('concurrency');

        Artisan::call('migrate:fresh', ['--database' => 'concurrency', '--force' => true]);
        $this->seed(MarketplaceCategorySeeder::class);
    }

    public function test_two_simultaneous_listing_approvals_for_one_remaining_slot_leave_one_published(): void
    {
        $outcomes = [];
        for ($round = 1; $round <= self::ROUNDS; $round++) {
            $vendor = $this->vendor(listingLimit: 1);
            $a = $this->listing($vendor);
            $b = $this->listing($vendor);

            [$r1, $r2] = $this->race(['listing', $a->id, $this->moderator()->id], ['listing', $b->id, $this->moderator()->id]);
            $outcomes[] = [$r1['status'], $r2['status']];

            $this->assertSame(1, $vendor->listings()->where('status', 'published')->count(), "round $round: exactly one listing may be live (got ".json_encode([$r1, $r2]).')');
            $this->assertSame(1, $vendor->listings()->where('status', 'pending')->count(), "round $round: the loser stays pending");
            $this->assertEqualsCanonicalizing([200, 409], [$r1['status'], $r2['status']], "round $round: one 200 and one 409 quota_exceeded");
            $loser = $r1['status'] === 409 ? $r1 : $r2;
            $this->assertSame('quota_exceeded', $loser['code']);
        }
        fwrite(STDERR, "\nlisting race outcomes per round: ".json_encode($outcomes)."\n");
    }

    public function test_two_simultaneous_overlapping_banner_approvals_from_different_vendors_leave_one_approved(): void
    {
        $outcomes = [];
        for ($round = 1; $round <= self::ROUNDS; $round++) {
            // Each round starts with an empty placement: the previous round's winner would otherwise
            // (correctly) conflict with both new banners.
            CatalogBanner::query()->delete();
            $v1 = $this->vendor(bannerLimit: 1);
            $v2 = $this->vendor(bannerLimit: 1);
            $b1 = $this->banner($v1);
            $b2 = $this->banner($v2);

            [$r1, $r2] = $this->race(['banner', $b1->id, $this->moderator()->id], ['banner', $b2->id, $this->moderator()->id]);
            $outcomes[] = [$r1['status'], $r2['status']];

            $approved = CatalogBanner::whereIn('id', [$b1->id, $b2->id])->where('status', 'approved')->count();
            $this->assertSame(1, $approved, "round $round: the placement may hold only one overlapping banner (got ".json_encode([$r1, $r2]).')');
            $statuses = [$r1['status'], $r2['status']];
            sort($statuses);
            $this->assertSame([200, 409], $statuses, "round $round: one 200 and one 409 banner_slot_conflict");
        }
        fwrite(STDERR, "\nbanner race outcomes per round: ".json_encode($outcomes)."\n");
    }

    // ---- harness -------------------------------------------------------------

    /**
     * Start two workers, wait until both are booted and released at the same instant, and return their outcomes.
     *
     * @return array{0: array{status:int,code:?string}, 1: array{status:int,code:?string}}
     */
    private function race(array $first, array $second): array
    {
        $startAt = microtime(true) + 6.0; // generous: PHP boot time on a cold machine
        $script = base_path('tests/Support/concurrent_approve.php');
        $procs = array_map(function (array $job) use ($script, $startAt) {
            $p = new Process([PHP_BINARY, $script, $job[0], (string) $job[1], (string) $job[2], sprintf('%.6F', $startAt)], base_path(), $this->dbEnv + ['PATH' => getenv('PATH') ?: '']);
            $p->setTimeout(60);
            $p->start();

            return $p;
        }, [$first, $second]);

        $out = [];
        foreach ($procs as $p) {
            $p->wait();
            $line = trim($p->getOutput());
            $decoded = json_decode(strrchr("\n".$line, "\n") ?: '', true);
            $this->assertNotNull($decoded, 'worker produced no result. stdout: '.$p->getOutput().' stderr: '.$p->getErrorOutput());
            $out[] = $decoded;
        }

        return $out;
    }

    private function moderator(): User
    {
        $u = User::create(['name' => 'Mod', 'phone' => '98'.random_int(10000000, 99999999), 'email' => 'mod'.uniqid().'@example.test', 'status' => 'active']);
        $u->roles()->attach(Role::where('slug', 'moderator')->pluck('id'));

        return $u;
    }

    private function vendor(int $listingLimit = 5, int $bannerLimit = 1): Vendor
    {
        $city = City::firstOrCreate(['slug' => 'bengaluru'], ['name' => 'Bengaluru', 'is_active' => true]);
        $loc = Locality::firstOrCreate(['city_id' => $city->id, 'slug' => 'domlur'], ['name' => 'Domlur']);
        $owner = User::create(['name' => 'Owner', 'phone' => '97'.random_int(10000000, 99999999), 'email' => 'own'.uniqid().'@example.test', 'status' => 'active']);

        $v = Vendor::create([
            'name' => 'Biz '.uniqid(), 'slug' => 'biz-'.uniqid(), 'category_id' => CatalogCategory::where('slug', 'pg-rentals')->value('id'),
            'city_id' => $city->id, 'locality_id' => $loc->id, 'status' => 'verified', 'submitted_at' => now()->subHours(5),
        ]);
        $v->members()->attach($owner->id, ['role' => 'owner']);
        VendorEntitlement::create([
            'vendor_id' => $v->id, 'status' => 'active', 'source' => 'test', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(29),
            'listing_limit' => $listingLimit, 'banner_limit' => $bannerLimit,
        ]);

        return $v;
    }

    private function listing(Vendor $v): CatalogListing
    {
        return CatalogListing::create([
            'vendor_id' => $v->id, 'category_id' => $v->category_id, 'city_id' => $v->city_id, 'locality_id' => $v->locality_id,
            'title' => 'Concurrent listing '.uniqid(), 'slug' => 'conc-'.uniqid(), 'attributes' => ['sharing' => 'Single'],
            'status' => 'pending', 'submitted_at' => now()->subHours(3),
        ]);
    }

    private function banner(Vendor $v): CatalogBanner
    {
        return CatalogBanner::create([
            'vendor_id' => $v->id, 'title' => 'Concurrent banner', 'alt_text' => 'A banner', 'image_path' => "banners/{$v->id}/x.jpg",
            'image_mime' => 'image/jpeg', 'target_url' => 'https://shop.example.com/offer', 'placement' => 'home_top',
            'starts_at' => now()->subHour(), 'ends_at' => now()->addDays(10), 'status' => 'pending', 'submitted_at' => now()->subHours(2),
        ]);
    }
}
