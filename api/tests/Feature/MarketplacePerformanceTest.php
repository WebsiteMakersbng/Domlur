<?php

namespace Tests\Feature;

use App\Models\CatalogCategory;
use App\Models\CatalogListing;
use App\Models\City;
use App\Models\CustomerContactReveal;
use App\Models\CustomerEntitlement;
use App\Models\Locality;
use App\Models\MarketplacePlan;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorEntitlement;
use Database\Seeders\MarketplaceCategorySeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Slice 7 — vendor Performance: listing views + contact reveals, ownership, aggregate-only. */
class MarketplacePerformanceTest extends ApiTestCase
{
    private Locality $domlur;

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.enabled' => true]);
        Carbon::setTestNow('2026-11-24 12:00:00');
        $this->seed(MarketplaceCategorySeeder::class);
        $city = City::firstOrCreate(['slug' => 'bengaluru'], ['name' => 'Bengaluru', 'is_active' => true]);
        $this->domlur = Locality::firstOrCreate(['city_id' => $city->id, 'slug' => 'domlur'], ['name' => 'Domlur']);
        DB::table('marketplace_metric_starts')->where('metric', 'listing_views')->update(['started_on' => '2026-11-01']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function vendor(): Vendor
    {
        $owner = $this->makeUser(['user']);
        $v = Vendor::create([
            'name' => 'Biz '.uniqid(), 'slug' => 'biz-'.uniqid(), 'category_id' => CatalogCategory::where('slug', 'pg-rentals')->value('id'),
            'city_id' => $this->domlur->city_id, 'locality_id' => $this->domlur->id, 'description' => 'A business', 'status' => 'verified',
        ]);
        $v->members()->attach($owner->id, ['role' => 'owner']);
        $v->contact()->create(['phone' => '9811122233', 'email' => 'private@biz.example', 'consent_at' => now()]);
        VendorEntitlement::create(['vendor_id' => $v->id, 'status' => 'active', 'source' => 'test', 'starts_at' => now()->subDays(10), 'ends_at' => now()->addDays(20), 'listing_limit' => 5, 'banner_limit' => 1]);

        return $v;
    }

    private function owner(Vendor $v): User
    {
        return $v->members()->first();
    }

    private function listing(Vendor $v, string $title = 'Stay'): CatalogListing
    {
        static $n = 0;
        $n++;

        return CatalogListing::create([
            'vendor_id' => $v->id, 'category_id' => $v->category_id, 'city_id' => $v->city_id, 'locality_id' => $v->locality_id,
            'title' => "$title $n", 'slug' => "perf-listing-$n-".uniqid(), 'summary' => 'S', 'attributes' => ['sharing' => 'Single'],
            'status' => 'published', 'published_at' => now()->subDays(5),
        ]);
    }

    private function viewRow(CatalogListing $l, string $day, int $views): void
    {
        DB::table('catalog_listing_daily_views')->insert(['listing_id' => $l->id, 'day' => $day, 'views' => $views]);
    }

    private function revealRow(CatalogListing $l, string $at, ?User $customer = null): void
    {
        $customer ??= $this->makeUser(['user']);
        $plan = MarketplacePlan::where('code', 'customer_30d')->firstOrFail();
        $w = CustomerEntitlement::create(['user_id' => $customer->id, 'plan_id' => $plan->id, 'starts_at' => now()->subDays(20), 'ends_at' => now()->addDays(10), 'status' => 'active', 'source' => 'test', 'reveal_limit' => 10]);
        CustomerContactReveal::create(['customer_entitlement_id' => $w->id, 'user_id' => $customer->id, 'catalog_listing_id' => $l->id, 'revealed_at' => $at]);
    }

    private function perf(User $u, Vendor $v, string $qs = '')
    {
        return $this->actingAs($u)->getJson("/api/v1/vendor/businesses/{$v->id}/performance$qs");
    }

    // ---- tracking ----------------------------------------------------------

    public function test_flag_off_and_signed_out(): void
    {
        $v = $this->vendor();
        $this->getJson("/api/v1/vendor/businesses/{$v->id}/performance")->assertUnauthorized();
        config(['marketplace.enabled' => false]);
        $this->perf($this->owner($v), $v)->assertNotFound();
    }

    public function test_public_listing_views_are_counted_per_day_and_reloads_count_again(): void
    {
        $l = $this->listing($this->vendor());
        $this->getJson("/api/v1/marketplace/listings/{$l->slug}")->assertOk();
        $this->getJson("/api/v1/marketplace/listings/{$l->slug}")->assertOk();
        Carbon::setTestNow('2026-11-25 09:00:00');
        $this->getJson("/api/v1/marketplace/listings/{$l->slug}")->assertOk();

        $this->assertSame(2, (int) DB::table('catalog_listing_daily_views')->where('listing_id', $l->id)->where('day', '2026-11-24')->value('views'));
        $this->assertSame(1, (int) DB::table('catalog_listing_daily_views')->where('listing_id', $l->id)->where('day', '2026-11-25')->value('views'));
    }

    public function test_not_counted_crawlers_head_own_team_unavailable_listings(): void
    {
        $v = $this->vendor();
        $l = $this->listing($v);
        $this->withHeader('User-Agent', 'Googlebot/2.1')->getJson("/api/v1/marketplace/listings/{$l->slug}")->assertOk();
        $this->withHeader('User-Agent', 'WhatsApp link preview')->getJson("/api/v1/marketplace/listings/{$l->slug}")->assertOk();
        $this->flushHeaders(); // headers set with withHeader() persist; from here on a normal browser
        $this->withHeader('User-Agent', 'Mozilla/5.0 (X11; Linux x86_64) Chrome/130');
        $this->call('HEAD', "/api/v1/marketplace/listings/{$l->slug}");
        $this->actingAs($this->owner($v))->getJson("/api/v1/marketplace/listings/{$l->slug}")->assertOk(); // own team
        $draft = $this->listing($v);
        $draft->update(['status' => 'draft']);
        $this->getJson("/api/v1/marketplace/listings/{$draft->slug}")->assertNotFound();
        $this->getJson('/api/v1/marketplace/listings/no-such')->assertNotFound();

        $this->assertSame(0, DB::table('catalog_listing_daily_views')->count());

        // A different signed-in customer IS counted.
        $c = $this->makeUser(['user']);
        $this->app['auth']->forgetGuards(); // the guard caches the previous request's user within one test
        $this->actingAs($c)->getJson("/api/v1/marketplace/listings/{$l->slug}")->assertOk();
        $this->assertSame(1, (int) DB::table('catalog_listing_daily_views')->sum('views'));
    }

    public function test_a_tracking_failure_never_breaks_the_public_page(): void
    {
        $l = $this->listing($this->vendor());
        \Illuminate\Support\Facades\Schema::drop('catalog_listing_daily_views');
        $this->getJson("/api/v1/marketplace/listings/{$l->slug}")->assertOk()->assertJsonPath('data.slug', $l->slug);
    }

    // ---- counts and filtering ----------------------------------------------

    public function test_totals_series_and_breakdown_match_the_data_and_the_date_filter(): void
    {
        $v = $this->vendor();
        $a = $this->listing($v, 'Alpha');
        $b = $this->listing($v, 'Beta');
        $this->viewRow($a, '2026-11-20', 5);
        $this->viewRow($a, '2026-11-22', 3);
        $this->viewRow($b, '2026-11-22', 4);
        $this->viewRow($b, '2026-11-05', 100); // outside the default 30-day window? (24th-29d = 26 Oct) -> inside; used below
        $this->revealRow($a, '2026-11-22 10:00:00');
        $this->revealRow($a, '2026-11-22 23:59:59');
        $this->revealRow($b, '2026-11-23 00:00:00');
        $this->revealRow($b, '2026-10-01 10:00:00'); // before the window

        // Window 20–23 Nov
        $res = $this->perf($this->owner($v), $v, '?from=2026-11-20&to=2026-11-23')->assertOk();
        $this->assertSame(['views' => 12, 'contact_reveals' => 3], $res->json('data.totals'));
        $byListing = collect($res->json('data.by_listing'))->keyBy('id');
        $this->assertSame(['views' => 8, 'contact_reveals' => 2], collect($byListing[$a->id])->only(['views', 'contact_reveals'])->all());
        $this->assertSame(['views' => 4, 'contact_reveals' => 1], collect($byListing[$b->id])->only(['views', 'contact_reveals'])->all());
        $series = collect($res->json('data.by_day'))->keyBy('date');
        $this->assertCount(4, $series);
        $this->assertSame(5, $series['2026-11-20']['views']);
        $this->assertSame(0, $series['2026-11-21']['views']);
        $this->assertSame(7, $series['2026-11-22']['views']);
        $this->assertSame(2, $series['2026-11-22']['contact_reveals']);
        $this->assertSame(1, $series['2026-11-23']['contact_reveals']);
        // sorted busiest first
        $this->assertSame($a->id, $res->json('data.by_listing.0.id'));

        // Default window is the last 30 days ending today and includes the 5th Nov views and the 1 Oct reveal is excluded.
        $def = $this->perf($this->owner($v), $v)->assertOk();
        $this->assertSame('2026-11-24', $def->json('data.range.to'));
        $this->assertSame('2026-10-26', $def->json('data.range.from'));
        $this->assertSame(112, $def->json('data.totals.views'));
        $this->assertSame(3, $def->json('data.totals.contact_reveals'));

        // Single day
        $one = $this->perf($this->owner($v), $v, '?from=2026-11-22&to=2026-11-22')->assertOk();
        $this->assertSame(['views' => 7, 'contact_reveals' => 2], $one->json('data.totals'));
    }

    public function test_repeat_reveals_in_one_pass_period_are_one_contact_reveal(): void
    {
        $v = $this->vendor();
        $l = $this->listing($v);
        $customer = $this->makeUser(['user']);
        $plan = MarketplacePlan::where('code', 'customer_30d')->firstOrFail();
        CustomerEntitlement::create(['user_id' => $customer->id, 'plan_id' => $plan->id, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(29), 'status' => 'active', 'source' => 'test', 'reveal_limit' => 10]);

        $this->actingAs($customer)->postJson("/api/v1/marketplace/listings/{$l->slug}/reveal-contact")->assertOk();
        $this->actingAs($customer)->postJson("/api/v1/marketplace/listings/{$l->slug}/reveal-contact")->assertOk();
        $this->actingAs($customer)->getJson("/api/v1/marketplace/listings/{$l->slug}/contact")->assertOk();

        $this->assertSame(1, $this->perf($this->owner($v), $v)->json('data.totals.contact_reveals'));
    }

    public function test_untracked_days_are_reported_not_shown_as_zero(): void
    {
        $v = $this->vendor();
        $l = $this->listing($v);
        $this->revealRow($l, '2026-10-20 10:00:00'); // reveals ARE reliable before tracking began

        $res = $this->perf($this->owner($v), $v, '?from=2026-10-19&to=2026-11-02')->assertOk();
        $this->assertSame('2026-11-01', $res->json('data.views_tracking.started_on'));
        $this->assertTrue($res->json('data.views_tracking.range_has_untracked_days'));
        $this->assertFalse($res->json('data.views_tracking.range_fully_untracked'));
        $series = collect($res->json('data.by_day'))->keyBy('date');
        $this->assertNull($series['2026-10-31']['views']);          // not recorded
        $this->assertSame(0, $series['2026-11-01']['views']);       // recorded: zero
        $this->assertSame(1, $series['2026-10-20']['contact_reveals']);

        $old = $this->perf($this->owner($v), $v, '?from=2026-10-01&to=2026-10-10')->assertOk();
        $this->assertTrue($old->json('data.views_tracking.range_fully_untracked'));
        $this->assertSame(0, $old->json('data.totals.views'));

        $recent = $this->perf($this->owner($v), $v, '?from=2026-11-05&to=2026-11-10')->assertOk();
        $this->assertFalse($recent->json('data.views_tracking.range_has_untracked_days'));
    }

    public function test_range_validation(): void
    {
        $v = $this->vendor();
        $o = $this->owner($v);
        $this->perf($o, $v, '?from=2026-11-10&to=2026-11-01')->assertStatus(422)->assertJsonPath('error.code', 'invalid_range');
        $this->perf($o, $v, '?from=2025-01-01&to=2026-11-24')->assertStatus(422)->assertJsonPath('error.code', 'range_too_long');
        $this->perf($o, $v, '?to=2026-12-31')->assertStatus(422);
        $this->perf($o, $v, '?from=yesterday')->assertStatus(422);
        $this->perf($o, $v, '?from=2025-11-23&to=2026-11-24')->assertStatus(422); // 367 days inclusive
        $this->perf($o, $v, '?from=2025-11-24&to=2026-11-24')->assertOk();        // exactly 366 days is allowed
    }

    public function test_a_business_with_no_listings_gets_zeros_and_an_empty_breakdown(): void
    {
        $v = $this->vendor();
        $res = $this->perf($this->owner($v), $v)->assertOk();
        $this->assertSame(['views' => 0, 'contact_reveals' => 0], $res->json('data.totals'));
        $this->assertSame([], $res->json('data.by_listing'));
    }

    // ---- ownership + aggregate-only ----------------------------------------

    public function test_another_business_staff_and_strangers_cannot_read_it_and_numbers_never_mix(): void
    {
        $a = $this->vendor();
        $b = $this->vendor();
        $la = $this->listing($a, 'Mine');
        $lb = $this->listing($b, 'Theirs');
        $this->viewRow($la, '2026-11-22', 2);
        $this->viewRow($lb, '2026-11-22', 50);
        $this->revealRow($lb, '2026-11-22 10:00:00');

        // Owner of A asking for B -> 404, and B's id is not confirmed to exist.
        $this->perf($this->owner($a), $b)->assertNotFound();
        $this->perf($this->owner($a), $b, '?from=2026-11-22&to=2026-11-22')->assertNotFound();
        $this->perf($this->makeUser(['user']), $a)->assertNotFound();
        foreach (['super_admin', 'moderator', 'support', 'billing'] as $role) {
            $this->perf($this->makeUser([$role]), $a)->assertNotFound(); // staff roles are not portal access
        }

        // A's own report contains only A's numbers.
        $res = $this->perf($this->owner($a), $a, '?from=2026-11-22&to=2026-11-22')->assertOk();
        $this->assertSame(['views' => 2, 'contact_reveals' => 0], $res->json('data.totals'));
        $this->assertSame([$la->id], collect($res->json('data.by_listing'))->pluck('id')->all());
        $this->assertStringNotContainsString('Theirs', $res->getContent());
    }

    public function test_response_is_aggregate_only(): void
    {
        $v = $this->vendor();
        $l = $this->listing($v);
        $customer = $this->makeUser(['user'], ['name' => 'Secret Customer', 'email' => 'secret.customer@example.test', 'phone' => '9876501234']);
        $this->revealRow($l, '2026-11-22 10:00:00', $customer);
        $this->viewRow($l, '2026-11-22', 1);

        $res = $this->perf($this->owner($v), $v, '?from=2026-11-22&to=2026-11-22')->assertOk();
        $body = $res->getContent();
        foreach (['Secret Customer', 'secret.customer@example.test', '9876501234', 'user_id', '9811122233', 'private@biz.example'] as $leak) {
            $this->assertStringNotContainsString($leak, $body, "leaked: $leak");
        }
        $this->assertSame(['range', 'totals', 'views_tracking', 'by_day', 'by_listing', 'notes'], array_keys($res->json('data')));
        $this->assertSame(['id', 'title', 'status', 'views', 'contact_reveals'], array_keys($res->json('data.by_listing.0')));
        $this->assertSame(['date', 'views', 'contact_reveals'], array_keys($res->json('data.by_day.0')));
        $this->assertStringContainsString('does not mean they called', $res->json('data.notes.contact_reveals'));
    }
}
