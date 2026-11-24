<?php

namespace Tests\Feature;

use App\Models\CatalogBanner;
use App\Models\CatalogCategory;
use App\Models\CatalogListing;
use App\Models\City;
use App\Models\Locality;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorEntitlement;
use App\Services\Audit\AuditLogger;
use App\Services\Marketplace\EntitlementService;
use App\Services\Marketplace\PlanTransitionService;
use Database\Seeders\MarketplaceCategorySeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Slice 9 follow-up: a lower-limit plan window must be in force for the PUBLIC site the moment it starts, with the scheduler idle and
 * the vendor never opening the dashboard. Every request below is an anonymous public read; no portal call and no artisan run
 * happens before the assertions unless a test says so.
 */
class MarketplaceDowngradeVisibilityTest extends ApiTestCase
{
    private Locality $domlur;

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.enabled' => true]);
        Carbon::setTestNow('2026-11-24 12:00:00');
        Storage::fake('local');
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

    /** Running window: $listings / $banners, ends in 10 days. The lower window is added by lower(). */
    private function vendor(int $listings = 5, int $banners = 3): Vendor
    {
        $owner = $this->makeUser(['user']);
        $v = Vendor::create([
            'name' => 'Biz '.uniqid(), 'slug' => 'biz-'.uniqid(), 'category_id' => CatalogCategory::where('slug', 'pg-rentals')->value('id'),
            'city_id' => $this->domlur->city_id, 'locality_id' => $this->domlur->id, 'description' => 'A business', 'status' => 'verified', 'submitted_at' => now()->subDays(40),
        ]);
        $v->members()->attach($owner->id, ['role' => 'owner']);
        $v->contact()->create(['phone' => '9811122233', 'email' => 'owner@biz.example', 'consent_at' => now()]);
        VendorEntitlement::create([
            'vendor_id' => $v->id, 'status' => 'active', 'source' => 'test', 'starts_at' => now()->subDays(20), 'ends_at' => now()->addDays(10),
            'listing_limit' => $listings, 'banner_limit' => $banners, 'transition_applied_at' => now()->subDays(20),
        ]);

        return $v;
    }

    private function lower(Vendor $v, int $listings, int $banners): VendorEntitlement
    {
        return VendorEntitlement::create([
            'vendor_id' => $v->id, 'status' => 'active', 'source' => 'test', 'starts_at' => now()->addDays(10), 'ends_at' => now()->addDays(40),
            'listing_limit' => $listings, 'banner_limit' => $banners,
        ]);
    }

    private function listing(Vendor $v, string $title, int $publishedDaysAgo): CatalogListing
    {
        static $n = 0;
        $n++;

        return CatalogListing::create([
            'vendor_id' => $v->id, 'category_id' => $v->category_id, 'city_id' => $v->city_id, 'locality_id' => $v->locality_id,
            'title' => $title, 'slug' => 'dv-listing-'.$n.'-'.uniqid(), 'summary' => 'S', 'attributes' => ['sharing' => 'Single'],
            'status' => 'published', 'published_at' => now()->subDays($publishedDaysAgo), 'submitted_at' => now()->subDays($publishedDaysAgo + 1),
        ]);
    }

    private function banner(Vendor $v, string $title, int $approvedDaysAgo, ?Carbon $start = null, ?Carbon $end = null): CatalogBanner
    {
        Storage::disk('local')->put("banners/{$v->id}/$title.jpg", 'bytes');

        return CatalogBanner::create([
            'vendor_id' => $v->id, 'title' => $title, 'alt_text' => 'A banner alt text', 'image_path' => "banners/{$v->id}/$title.jpg", 'image_mime' => 'image/jpeg',
            'target_url' => 'https://shop.example.com/x', 'placement' => 'home_top', 'starts_at' => $start ?? now()->subDays(30), 'ends_at' => $end ?? now()->addDays(90),
            'status' => 'approved', 'approved_at' => now()->subDays($approvedDaysAgo), 'submitted_at' => now()->subDays($approvedDaysAgo + 1),
        ]);
    }

    /** Move the clock past the moment the lower window starts. */
    private function crossBoundary(int $seconds = 1): void
    {
        Carbon::setTestNow(now()->addDays(10)->addSeconds($seconds));
    }

    private function publicTitles(): array
    {
        return collect($this->getJson('/api/v1/marketplace/listings?per_page=48')->assertOk()->json('data'))->pluck('title')->sort()->values()->all();
    }

    private function publicBanners(): array
    {
        return collect($this->getJson('/api/v1/marketplace/banners?placement=home_top')->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
    }

    private function nothingRanYet(): void
    {
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'marketplace.plan_transition_applied')->count());
    }

    // ---- listing results ---------------------------------------------------

    public function test_public_listing_results_drop_the_excess_the_moment_the_window_starts_with_the_scheduler_idle(): void
    {
        $v = $this->vendor();
        foreach ([['Oldest', 30], ['Second', 20], ['Third', 10], ['Newest', 1]] as [$t, $d]) {
            $this->listing($v, $t, $d);
        }
        $this->lower($v, 2, 3);

        $this->assertSame(['Newest', 'Oldest', 'Second', 'Third'], $this->publicTitles()); // before: everything is public

        $this->crossBoundary();
        $this->assertSame(['Oldest', 'Second'], $this->publicTitles());                    // the oldest two (the fallback) survive
        $this->assertSame(['Oldest', 'Second'], $v->listings()->where('status', 'published')->orderBy('id')->pluck('title')->sort()->values()->all());
        $this->assertSame(['Newest', 'Third'], $v->listings()->where('status', 'paused')->pluck('title')->sort()->values()->all());
    }

    public function test_category_counts_follow_the_new_limit_too(): void
    {
        $v = $this->vendor();
        foreach ([30, 20, 10, 1] as $i => $d) {
            $this->listing($v, "L$i", $d);
        }
        $this->lower($v, 1, 3);
        $before = collect($this->getJson('/api/v1/marketplace/categories')->json('data'))->firstWhere('slug', 'pg-rentals');
        $this->crossBoundary();
        $after = collect($this->getJson('/api/v1/marketplace/categories')->json('data'))->firstWhere('slug', 'pg-rentals');
        $countKey = collect(array_keys($before))->first(fn ($k) => str_contains($k, 'count'));
        $this->assertSame(4, $before[$countKey]);
        $this->assertSame(1, $after[$countKey]);
    }

    public function test_the_boundary_is_exact(): void
    {
        $v = $this->vendor();
        $this->listing($v, 'Old', 30);
        $this->listing($v, 'New', 1);
        $w = $this->lower($v, 1, 3);

        Carbon::setTestNow($w->starts_at->copy()->subSecond());
        $this->assertSame(['New', 'Old'], $this->publicTitles());       // one second before: untouched
        $this->nothingRanYet();

        Carbon::setTestNow($w->starts_at->copy());                       // exactly at the start
        $this->assertSame(['Old'], $this->publicTitles());
    }

    // ---- direct listing detail --------------------------------------------

    public function test_direct_listing_detail_404s_for_paused_items_and_still_serves_the_kept_ones(): void
    {
        $v = $this->vendor();
        $keep = $this->listing($v, 'Keep', 30);
        $drop = $this->listing($v, 'Drop', 1);
        $this->lower($v, 1, 3);

        $this->getJson("/api/v1/marketplace/listings/{$drop->slug}")->assertOk(); // before: both reachable
        $this->crossBoundary();

        // The FIRST public read after the boundary is a direct detail request for the item that must be hidden.
        $this->getJson("/api/v1/marketplace/listings/{$drop->slug}")->assertNotFound()->assertJsonPath('error.code', 'listing_not_found');
        $this->getJson("/api/v1/marketplace/listings/{$keep->slug}")->assertOk()->assertJsonPath('data.title', 'Keep');
    }

    public function test_protected_contact_and_reporting_also_refuse_a_listing_hidden_by_the_new_plan(): void
    {
        $v = $this->vendor();
        $this->listing($v, 'Keep', 30);
        $drop = $this->listing($v, 'Drop', 1);
        $this->lower($v, 1, 3);
        $customer = $this->makeUser(['user']);
        $this->crossBoundary();

        $this->actingAs($customer)->postJson("/api/v1/marketplace/listings/{$drop->slug}/reveal-contact")->assertNotFound();
        $this->actingAs($customer)->postJson("/api/v1/marketplace/listings/{$drop->slug}/report", ['reason_code' => 'spam'])->assertNotFound();
    }

    // ---- banners -----------------------------------------------------------

    public function test_banners_above_the_new_limit_stop_showing_and_their_artwork_is_no_longer_served(): void
    {
        $v = $this->vendor();
        $b1 = $this->banner($v, 'b1', 20);
        $b2 = $this->banner($v, 'b2', 10);
        $b3 = $this->banner($v, 'b3', 2);
        $this->lower($v, 5, 1);

        $this->assertSame([$b1->id, $b2->id, $b3->id], $this->publicBanners()); // placements are not exclusive across the seeded rows here
        $this->crossBoundary();
        $this->assertSame([$b1->id], $this->publicBanners());
        $this->getJson("/api/v1/marketplace/banners/{$b1->id}/image")->assertOk();
        $this->getJson("/api/v1/marketplace/banners/{$b2->id}/image")->assertNotFound();
        $this->getJson("/api/v1/marketplace/banners/{$b3->id}/image")->assertNotFound();
        $this->assertSame(['paused', 'paused', 'approved'], [$b3->fresh()->status, $b2->fresh()->status, $b1->fresh()->status]);
    }

    public function test_a_zero_banner_limit_clears_the_strip_and_ended_banners_are_ignored(): void
    {
        $v = $this->vendor();
        $this->banner($v, 'live', 5);
        $ended = $this->banner($v, 'ended', 40, now()->subDays(60), now()->subDays(2));
        $this->lower($v, 5, 0);
        $this->crossBoundary();
        $this->assertSame([], $this->publicBanners());
        $this->assertSame('approved', $ended->fresh()->status); // holds no slot, so it is not touched
    }

    // ---- the vendor's choice is honoured on the public path ---------------

    public function test_a_saved_selection_is_what_the_public_sees_after_the_boundary(): void
    {
        $v = $this->vendor();
        $old = $this->listing($v, 'Old', 30);
        $this->listing($v, 'Mid', 10);
        $new = $this->listing($v, 'New', 1);
        $b1 = $this->banner($v, 'b1', 20);
        $b2 = $this->banner($v, 'b2', 2);
        $w = $this->lower($v, 2, 1);
        // Chosen through the portal BEFORE the boundary (that is the only vendor action involved).
        $owner = $v->members()->first();
        $this->actingAs($owner)->putJson("/api/v1/vendor/businesses/{$v->id}/plan-transition/selection", ['listing_ids' => [$new->id], 'banner_ids' => [$b2->id]])->assertOk();
        $this->app['auth']->forgetGuards();

        $this->crossBoundary();
        // Selection first (New), the free slot goes to the oldest remaining (Old); the banner choice beats the older banner.
        $this->assertSame(['New', 'Old'], $this->publicTitles());
        $this->assertSame([$b2->id], $this->publicBanners());
        $this->assertNotNull($w->fresh()->transition_applied_at);
    }

    // ---- the scheduled run later keeps the same items ---------------------

    public function test_the_scheduled_command_after_a_public_read_changes_nothing(): void
    {
        $v = $this->vendor();
        $this->listing($v, 'Old', 30);
        $this->listing($v, 'Mid', 10);
        $this->listing($v, 'New', 1);
        $this->banner($v, 'b1', 20);
        $this->banner($v, 'b2', 2);
        $this->lower($v, 2, 1);
        $this->crossBoundary();

        $listings = $this->publicTitles();
        $banners = $this->publicBanners();
        $state = fn () => [$v->listings()->orderBy('id')->pluck('status', 'title')->all(), $v->banners()->orderBy('id')->pluck('status', 'title')->all()];
        $afterPublic = $state();

        Artisan::call('marketplace:plans:apply-transitions');        // the scheduler finally wakes up
        Carbon::setTestNow(now()->addMinutes(5));
        Artisan::call('marketplace:plans:apply-transitions');
        $this->assertSame($afterPublic, $state());
        $this->assertSame($listings, $this->publicTitles());
        $this->assertSame($banners, $this->publicBanners());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'marketplace.plan_transition_applied')->count()); // applied once, not re-applied
    }

    public function test_either_order_gives_the_same_items(): void
    {
        $build = function () {
            $v = $this->vendor();
            $this->listing($v, 'Old', 30);
            $this->listing($v, 'Mid', 10);
            $this->listing($v, 'New', 1);
            $this->banner($v, 'b1', 20);
            $this->banner($v, 'b2', 2);
            $this->lower($v, 2, 1);

            return $v;
        };
        $a = $build();
        $b = $build();
        $this->crossBoundary();

        $this->getJson('/api/v1/marketplace/listings')->assertOk();             // A: the public read decides first
        $this->actingAs($b->members()->first())->getJson("/api/v1/vendor/businesses/{$b->id}/listings")->assertOk(); // B: the portal decides first
        Artisan::call('marketplace:plans:apply-transitions');
        $pattern = fn (Vendor $v) => [$v->listings()->orderBy('id')->pluck('status')->all(), $v->banners()->orderBy('id')->pluck('status')->all()];
        $this->assertSame($pattern($a), $pattern($b));
        $this->assertSame(['published', 'published', 'paused'], $pattern($a)[0]);
        $this->assertSame(['approved', 'paused'], $pattern($a)[1]);
    }

    // ---- what must NOT change ----------------------------------------------

    public function test_other_businesses_and_non_downgrades_are_untouched(): void
    {
        $changing = $this->vendor();
        $this->listing($changing, 'C-old', 30);
        $this->listing($changing, 'C-new', 1);
        $this->lower($changing, 1, 3);

        $steady = $this->vendor();                                // no upcoming window at all (its running window simply lasts longer)
        VendorEntitlement::where('vendor_id', $steady->id)->update(['ends_at' => now()->addDays(90)]);
        $this->listing($steady, 'S-a', 20);
        $this->listing($steady, 'S-b', 10);
        $this->listing($steady, 'S-c', 5);

        $bigger = $this->vendor(2, 1);                            // the next window is HIGHER
        $this->listing($bigger, 'B-a', 20);
        $this->listing($bigger, 'B-b', 10);
        $this->lower($bigger, 10, 5);

        $this->crossBoundary();
        $this->assertSame(['B-a', 'B-b', 'C-old', 'S-a', 'S-b', 'S-c'], $this->publicTitles());
    }

    public function test_nothing_is_paused_before_the_window_starts_even_with_many_public_reads(): void
    {
        $v = $this->vendor();
        $this->listing($v, 'A', 30);
        $this->listing($v, 'B', 1);
        $this->lower($v, 1, 3);
        Carbon::setTestNow(now()->addDays(10)->subSecond());
        for ($i = 0; $i < 3; $i++) {
            $this->assertSame(['A', 'B'], $this->publicTitles());
        }
        $this->nothingRanYet();
        $this->assertSame(0, $v->listings()->where('status', 'paused')->count());
    }

    public function test_when_applying_fails_the_public_page_still_loads_but_serves_none_of_that_businesss_items(): void
    {
        $v = $this->vendor();
        $this->listing($v, 'A', 30);
        $b = $this->listing($v, 'B', 1);
        $b1 = $this->banner($v, 'b1', 20);
        $b2 = $this->banner($v, 'b2', 2);
        $this->lower($v, 1, 1);
        $other = $this->vendor();                           // an unrelated, healthy business
        VendorEntitlement::where('vendor_id', $other->id)->update(['ends_at' => now()->addDays(90)]);
        $this->listing($other, 'Other', 5);
        $this->crossBoundary();
        Schema::drop('vendor_entitlement_keeps');           // applying reads this table, so it throws for every business with a due window

        // Status AND content: the page loads, but nothing above the new limit (in fact nothing of that business) is served.
        $this->assertSame(['Other'], $this->publicTitles());
        $this->getJson("/api/v1/marketplace/listings/{$b->slug}")->assertNotFound();
        $this->assertSame([], $this->publicBanners());
        $this->getJson("/api/v1/marketplace/banners/{$b2->id}/image")->assertNotFound();
        $this->getJson("/api/v1/marketplace/banners/{$b1->id}/image")->assertNotFound();
        $count = collect($this->getJson('/api/v1/marketplace/categories')->json('data'))->firstWhere('slug', 'pg-rentals');
        $this->assertSame(1, $count[collect(array_keys($count))->first(fn ($k) => str_contains($k, 'count'))]);
        $this->assertSame(0, $v->listings()->where('status', 'paused')->count()); // rolled back whole, nothing half-applied
        $this->assertNull(VendorEntitlement::where('vendor_id', $v->id)->where('starts_at', '<=', now())->orderByDesc('id')->first()->transition_applied_at);
    }

    public function test_once_applying_works_again_the_right_items_come_back_and_nothing_extra(): void
    {
        $v = $this->vendor();
        $this->listing($v, 'A', 30);
        $this->listing($v, 'B', 1);
        $b1 = $this->banner($v, 'b1', 20);
        $this->banner($v, 'b2', 2);
        $this->lower($v, 1, 1);
        $this->crossBoundary();
        Schema::drop('vendor_entitlement_keeps');
        $this->assertSame([], $this->publicTitles());                      // failing: closed

        Schema::create('vendor_entitlement_keeps', function (\Illuminate\Database\Schema\Blueprint $t) { // the fault is fixed
            $t->id();
            $t->foreignId('entitlement_id')->constrained('vendor_entitlements')->cascadeOnDelete();
            $t->string('item_type', 10);
            $t->unsignedBigInteger('item_id');
            $t->timestamps();
        });
        $this->assertSame(['A'], $this->publicTitles());                   // exactly the fallback set: the oldest within the limit
        $this->assertSame([$b1->id], $this->publicBanners());
    }

    public function test_one_business_failing_does_not_stop_another_from_being_applied(): void
    {
        $bad = $this->vendor();
        $this->listing($bad, 'Bad-old', 30);
        $this->listing($bad, 'Bad-new', 1);
        $this->lower($bad, 1, 3);
        $good = $this->vendor();
        VendorEntitlement::where('vendor_id', $good->id)->update(['ends_at' => now()->addDays(10)]);
        $this->listing($good, 'Good-old', 30);
        $this->listing($good, 'Good-new', 1);
        $this->lower($good, 1, 3);
        $this->crossBoundary();

        // Make applying throw for ONE business only.
        $badId = $bad->id;
        $this->app->bind(PlanTransitionService::class, fn ($app) => new class($app->make(EntitlementService::class), $app->make(AuditLogger::class), $badId) extends PlanTransitionService {
            public function __construct(EntitlementService $e, AuditLogger $a, private int $failFor)
            {
                parent::__construct($e, $a);
            }

            public function applyDueFor(Vendor $vendor): array
            {
                if ($vendor->id === $this->failFor) {
                    throw new \RuntimeException('induced failure');
                }

                return parent::applyDueFor($vendor);
            }
        });

        $this->assertSame(['Good-old'], $this->publicTitles());            // the healthy business is applied; the failing one serves nothing
    }
}
