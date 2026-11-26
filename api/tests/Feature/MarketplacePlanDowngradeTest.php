<?php

namespace Tests\Feature;

use App\Models\CatalogBanner;
use App\Models\CatalogCategory;
use App\Models\CatalogListing;
use App\Models\City;
use App\Models\Locality;
use App\Models\MarketplaceOrder;
use App\Models\MarketplacePlan;
use App\Models\Notification;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorEntitlement;
use App\Services\Marketplace\EntitlementService;
use App\Services\Marketplace\PlanTransitionService;
use Database\Seeders\MarketplaceCategorySeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

/** Slice 9 — a lower-limit plan window: preview, choice, server-side pause when it starts, fallback, resume rules. */
class MarketplacePlanDowngradeTest extends ApiTestCase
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

    /** A verified business on a current window (5 listings / 2 banners, ends in 10 days). */
    private function vendor(?User $owner = null, int $listings = 5, int $banners = 2): Vendor
    {
        $owner ??= $this->makeUser(['user']);
        $v = Vendor::create([
            'name' => 'Biz '.uniqid(), 'slug' => 'biz-'.uniqid(), 'category_id' => CatalogCategory::where('slug', 'pg-rentals')->value('id'),
            'city_id' => $this->domlur->city_id, 'locality_id' => $this->domlur->id, 'description' => 'A business', 'status' => 'verified',
            'submitted_at' => now()->subDays(40),
        ]);
        $v->members()->attach($owner->id, ['role' => 'owner']);
        $v->contact()->create(['phone' => '9811122233', 'email' => 'owner@biz.example', 'consent_at' => now()]);
        VendorEntitlement::create([
            'vendor_id' => $v->id, 'status' => 'active', 'source' => 'test', 'starts_at' => now()->subDays(20), 'ends_at' => now()->addDays(10),
            'listing_limit' => $listings, 'banner_limit' => $banners, 'transition_applied_at' => now()->subDays(20),
        ]);

        return $v;
    }

    private function owner(Vendor $v): User
    {
        return $v->members()->wherePivot('role', 'owner')->first();
    }

    /** The lower window that starts when the current one ends (in 10 days). */
    private function lowerWindow(Vendor $v, int $listings, int $banners): VendorEntitlement
    {
        return VendorEntitlement::create([
            'vendor_id' => $v->id, 'status' => 'active', 'source' => 'test', 'starts_at' => now()->addDays(10), 'ends_at' => now()->addDays(40),
            'listing_limit' => $listings, 'banner_limit' => $banners,
        ]);
    }

    private function listing(Vendor $v, string $title, ?Carbon $publishedAt = null, string $status = 'published'): CatalogListing
    {
        static $n = 0;
        $n++;

        return CatalogListing::create([
            'vendor_id' => $v->id, 'category_id' => $v->category_id, 'city_id' => $v->city_id, 'locality_id' => $v->locality_id,
            'title' => $title, 'slug' => "dg-listing-$n-".uniqid(), 'summary' => 'S', 'attributes' => ['sharing' => 'Single'],
            'status' => $status, 'published_at' => $publishedAt ?? now()->subDays(5), 'submitted_at' => now()->subDays(6),
        ]);
    }

    private function banner(Vendor $v, string $title, ?Carbon $approvedAt = null, string $status = 'approved', array $over = []): CatalogBanner
    {
        Storage::disk('local')->put("banners/{$v->id}/$title.jpg", 'bytes');

        return CatalogBanner::create($over + [
            'vendor_id' => $v->id, 'title' => $title, 'alt_text' => 'A banner alt text', 'image_path' => "banners/{$v->id}/$title.jpg", 'image_mime' => 'image/jpeg',
            'target_url' => 'https://shop.example.com/x', 'placement' => 'home_top', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(60),
            'status' => $status, 'approved_at' => $approvedAt ?? now()->subDays(5), 'submitted_at' => now()->subDays(6),
        ]);
    }

    private function api(User $u, string $method, string $path, array $body = [])
    {
        return $this->actingAs($u)->json($method, "/api/v1/vendor/businesses$path", $body);
    }

    private function preview(Vendor $v)
    {
        return $this->api($this->owner($v), 'GET', "/{$v->id}/plan-transition")->assertOk()->json('data.transition');
    }

    private function statuses(Vendor $v): array
    {
        return $v->listings()->orderBy('id')->pluck('status', 'title')->all();
    }

    private function startLowerWindow(): void
    {
        Carbon::setTestNow(now()->addDays(10)->addMinute());
        $this->app['auth']->forgetGuards();
    }

    // ---- preview + fallback ordering ---------------------------------------

    public function test_no_preview_without_an_upcoming_window_and_none_for_a_higher_or_equal_one(): void
    {
        $v = $this->vendor();
        $this->listing($v, 'A');
        $this->assertNull($this->preview($v));
        $this->lowerWindow($v, 5, 2); // same limits: nothing to warn about
        $this->assertNull($this->preview($v));
    }

    public function test_preview_shows_what_will_pause_using_the_oldest_first_fallback(): void
    {
        $v = $this->vendor();
        $this->listing($v, 'Newest', now()->subDays(1));
        $this->listing($v, 'Oldest', now()->subDays(30));
        $this->listing($v, 'Middle', now()->subDays(10));
        $this->lowerWindow($v, 2, 2);

        $t = $this->preview($v);
        $this->assertSame(['listings' => 5, 'banners' => 2], $t['from']);
        $this->assertSame(['listings' => 2, 'banners' => 2], $t['to']);
        $this->assertTrue($t['needs_choice']);
        $this->assertFalse($t['selection_saved']);
        $this->assertSame(1, $t['listings']['will_pause']);
        $items = collect($t['listings']['items'])->keyBy('title');
        $this->assertSame([true, true, false], [$items['Oldest']['will_keep'], $items['Middle']['will_keep'], $items['Newest']['will_keep']]);
        $this->assertSame(['Oldest', 'Middle', 'Newest'], collect($t['listings']['items'])->pluck('title')->all()); // listed oldest first
    }

    public function test_equal_approval_dates_are_broken_by_the_lower_id(): void
    {
        $v = $this->vendor();
        $same = now()->subDays(3);
        $first = $this->listing($v, 'First', $same);
        $second = $this->listing($v, 'Second', $same);
        $third = $this->listing($v, 'Third', $same);
        $this->lowerWindow($v, 2, 2);
        $keep = collect($this->preview($v)['listings']['items'])->where('will_keep', true)->pluck('id')->all();
        $this->assertSame([$first->id, $second->id], $keep);

        $b1 = $this->banner($v, 'b-one', $same);
        $b2 = $this->banner($v, 'b-two', $same, 'approved', ['starts_at' => now()->subDay(), 'ends_at' => now()->addDays(60)]);
        VendorEntitlement::where('vendor_id', $v->id)->where('starts_at', '>', now())->update(['banner_limit' => 1]);
        $keepB = collect($this->preview($v)['banners']['items'])->where('will_keep', true)->pluck('id')->all();
        $this->assertSame([$b1->id], $keepB);
    }

    // ---- choosing what to keep ---------------------------------------------

    public function test_the_owner_can_choose_and_the_preview_reflects_it(): void
    {
        $v = $this->vendor();
        $old = $this->listing($v, 'Old', now()->subDays(30));
        $mid = $this->listing($v, 'Mid', now()->subDays(10));
        $new = $this->listing($v, 'New', now()->subDays(1));
        $this->lowerWindow($v, 2, 2);

        $this->api($this->owner($v), 'PUT', "/{$v->id}/plan-transition/selection", ['listing_ids' => [$new->id, $mid->id], 'banner_ids' => []])->assertOk();
        $t = $this->preview($v);
        $this->assertTrue($t['selection_saved']);
        $keep = collect($t['listings']['items'])->where('will_keep', true)->pluck('title')->sort()->values()->all();
        $this->assertSame(['Mid', 'New'], $keep);
        $this->assertDatabaseHas('audit_logs', ['action' => 'marketplace.plan_transition_selection_saved', 'user_id' => $this->owner($v)->id]);

        $this->api($this->owner($v), 'DELETE', "/{$v->id}/plan-transition/selection")->assertOk()->assertJsonPath('data.transition.selection_saved', false);
        $this->assertSame(0, \DB::table('vendor_entitlement_keeps')->count());
    }

    public function test_selection_validation_ownership_and_limits(): void
    {
        $v = $this->vendor();
        $a = $this->listing($v, 'A');
        $b = $this->listing($v, 'B');
        $c = $this->listing($v, 'C');
        $draft = $this->listing($v, 'Draft', null, 'draft');
        $other = $this->vendor();
        $foreign = $this->listing($other, 'Foreign');
        $this->lowerWindow($v, 2, 2);
        $o = $this->owner($v);
        $put = fn ($u, array $b2) => $this->api($u, 'PUT', "/{$v->id}/plan-transition/selection", $b2);

        $put($o, ['listing_ids' => [$a->id, $b->id, $c->id], 'banner_ids' => []])->assertStatus(422)->assertJsonPath('error.code', 'selection_too_large');
        $put($o, ['listing_ids' => [$draft->id], 'banner_ids' => []])->assertStatus(422)->assertJsonPath('error.code', 'invalid_selection');
        $put($o, ['listing_ids' => [$foreign->id], 'banner_ids' => []])->assertStatus(422)->assertJsonPath('error.code', 'invalid_selection');
        $put($o, ['listing_ids' => [], 'banner_ids' => [9999]])->assertStatus(422);
        $put($o, ['listing_ids' => 'x', 'banner_ids' => []])->assertStatus(422);

        $staff = $this->makeUser(['user']);
        $v->members()->attach($staff->id, ['role' => 'staff']);
        $put($staff, ['listing_ids' => [$a->id], 'banner_ids' => []])->assertForbidden();     // owner only
        $this->api($staff, 'GET', "/{$v->id}/plan-transition")->assertOk();                   // but any member can look
        $this->api($staff, 'DELETE', "/{$v->id}/plan-transition/selection")->assertForbidden();

        $stranger = $this->makeUser(['user']);
        $put($stranger, ['listing_ids' => [], 'banner_ids' => []])->assertNotFound();           // other business: 404
        $this->api($stranger, 'GET', "/{$v->id}/plan-transition")->assertNotFound();
        $this->assertSame(0, \DB::table('vendor_entitlement_keeps')->count());

        $v->update(['status' => 'suspended']);
        $put($o, ['listing_ids' => [$a->id], 'banner_ids' => []])->assertStatus(403)->assertJsonPath('error.code', 'vendor_suspended');
    }

    public function test_choosing_with_no_upcoming_change_is_refused(): void
    {
        $v = $this->vendor();
        $this->api($this->owner($v), 'PUT', "/{$v->id}/plan-transition/selection", ['listing_ids' => [], 'banner_ids' => []])->assertStatus(409)->assertJsonPath('error.code', 'no_upcoming_change');
    }

    // ---- the transition itself ---------------------------------------------

    public function test_nothing_changes_before_the_lower_window_starts(): void
    {
        $v = $this->vendor();
        foreach (['A', 'B', 'C'] as $t) {
            $this->listing($v, $t);
        }
        $this->lowerWindow($v, 1, 2);
        $this->api($this->owner($v), 'GET', "/{$v->id}/listings")->assertOk();
        Artisan::call('marketplace:plans:apply-transitions');
        $this->assertSame(3, $v->listings()->where('status', 'published')->count());
    }

    public function test_when_the_window_starts_the_excess_is_paused_following_the_choice_then_the_fallback(): void
    {
        $v = $this->vendor();
        $old = $this->listing($v, 'Old', now()->subDays(30));
        $mid = $this->listing($v, 'Mid', now()->subDays(10));
        $new = $this->listing($v, 'New', now()->subDays(1));
        $newest = $this->listing($v, 'Newest', now()->subHours(1));
        $window = $this->lowerWindow($v, 2, 2);
        // The vendor keeps "Newest" and leaves the other slot to the fallback (oldest = "Old").
        $this->api($this->owner($v), 'PUT', "/{$v->id}/plan-transition/selection", ['listing_ids' => [$newest->id], 'banner_ids' => []])->assertOk();

        $this->startLowerWindow();
        $this->api($this->owner($v), 'GET', "/{$v->id}/listings")->assertOk(); // first portal request applies it

        $this->assertSame(['Old' => 'published', 'Mid' => 'paused', 'New' => 'paused', 'Newest' => 'published'], $this->statuses($v));
        $this->assertSame(2, $v->listings()->where('status', 'published')->count());
        $mid->refresh();
        $this->assertSame('plan_downgrade', $mid->pause_reason);
        $this->assertNotNull($mid->paused_at);
        $this->assertNotNull($window->fresh()->transition_applied_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'marketplace.plan_transition_applied']);
        $this->assertTrue(Notification::where('user_id', $this->owner($v)->id)->where('title', 'like', 'Plan change%')->exists());

        // Paused content is not public; kept content is.
        $this->getJson("/api/v1/marketplace/listings/{$mid->slug}")->assertNotFound();
        $this->getJson("/api/v1/marketplace/listings/{$old->slug}")->assertOk();
    }

    public function test_with_no_selection_the_oldest_approved_items_are_kept_and_it_is_applied_once(): void
    {
        $v = $this->vendor();
        $this->listing($v, 'New', now()->subDays(1));
        $this->listing($v, 'Old', now()->subDays(30));
        $this->listing($v, 'Mid', now()->subDays(10));
        $this->lowerWindow($v, 2, 2);
        $this->startLowerWindow();

        $this->assertSame(['New' => 'paused', 'Old' => 'published', 'Mid' => 'published'], (function () use ($v) {
            $this->api($this->owner($v), 'GET', "/{$v->id}/listings")->assertOk();

            return $this->statuses($v);
        })());

        // Running it again (command, another request) changes nothing and logs no second transition.
        Artisan::call('marketplace:plans:apply-transitions');
        $this->api($this->owner($v), 'GET', "/{$v->id}/listings")->assertOk();
        $this->assertSame(1, \DB::table('audit_logs')->where('action', 'marketplace.plan_transition_applied')->count());
        $this->assertSame(2, $v->listings()->where('status', 'published')->count());
    }

    public function test_the_scheduled_command_applies_it_without_any_vendor_request(): void
    {
        $v = $this->vendor();
        $this->listing($v, 'A', now()->subDays(9));
        $this->listing($v, 'B', now()->subDays(8));
        $this->listing($v, 'C', now()->subDays(7));
        $this->lowerWindow($v, 1, 2);
        $this->startLowerWindow();
        Artisan::call('marketplace:plans:apply-transitions');
        $this->assertSame(['A' => 'published', 'B' => 'paused', 'C' => 'paused'], $this->statuses($v));
    }

    public function test_banners_follow_the_same_rules_including_a_zero_limit(): void
    {
        $v = $this->vendor();
        $b1 = $this->banner($v, 'b1', now()->subDays(20));
        $b2 = $this->banner($v, 'b2', now()->subDays(10));
        $ended = $this->banner($v, 'ended', now()->subDays(40), 'approved', ['starts_at' => now()->subDays(30), 'ends_at' => now()->subDay()]);
        $rev = $b2->revisions()->create(['title' => 'Edit', 'alt_text' => 'An edit alt text', 'target_url' => 'https://shop.example.com/y', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(30),
            'status' => 'pending', 'pending_for' => $b2->id, 'submitted_at' => now(), 'image_path' => 'banners/x/rev.jpg', 'image_mime' => 'image/jpeg']);
        Storage::disk('local')->put('banners/x/rev.jpg', 'rev');
        $this->lowerWindow($v, 5, 0); // the sandbox Lite plan has no banner slots
        $t = $this->preview($v);
        $this->assertSame(2, $t['banners']['live']);           // the ended banner holds no slot
        $this->assertSame(2, $t['banners']['will_pause']);

        $this->startLowerWindow();
        $this->api($this->owner($v), 'GET', "/{$v->id}/banners")->assertOk();
        $this->assertSame(['paused', 'paused', 'approved'], [$b1->fresh()->status, $b2->fresh()->status, $ended->fresh()->status]);
        $this->assertSame('withdrawn', $rev->fresh()->status);   // a waiting change cannot outlive the pause
        Storage::disk('local')->assertMissing('banners/x/rev.jpg');
        $this->assertSame([], $this->getJson('/api/v1/marketplace/banners?placement=home_top')->json('data'));
    }

    public function test_a_higher_limit_window_pauses_nothing_and_is_still_stamped(): void
    {
        $v = $this->vendor(null, 2, 1);
        $this->listing($v, 'A');
        $this->listing($v, 'B');
        $w = $this->lowerWindow($v, 10, 3);
        $this->startLowerWindow();
        $this->api($this->owner($v), 'GET', "/{$v->id}/listings")->assertOk();
        $this->assertSame(2, $v->listings()->where('status', 'published')->count());
        $this->assertNotNull($w->fresh()->transition_applied_at);
    }

    public function test_pending_and_draft_items_are_untouched_and_a_pending_revision_on_a_paused_listing_is_closed(): void
    {
        $v = $this->vendor();
        $a = $this->listing($v, 'A', now()->subDays(9));
        $b = $this->listing($v, 'B', now()->subDays(1));
        $pending = $this->listing($v, 'Pending', null, 'pending');
        $draft = $this->listing($v, 'Draft', null, 'draft');
        $rev = $b->revisions()->create(['data' => ['title' => 'B2'], 'status' => 'pending', 'submitted_at' => now()]);
        $this->lowerWindow($v, 1, 2);
        $this->startLowerWindow();
        $this->api($this->owner($v), 'GET', "/{$v->id}/listings")->assertOk();
        $this->assertSame(['published', 'paused', 'pending', 'draft'], [$a->fresh()->status, $b->fresh()->status, $pending->fresh()->status, $draft->fresh()->status]);
        $this->assertSame('rejected', $rev->fresh()->status);
    }

    // ---- quota enforcement after the change --------------------------------

    public function test_new_limits_are_enforced_for_publishing_and_staff_approval(): void
    {
        $v = $this->vendor();
        $this->listing($v, 'A', now()->subDays(9));
        $this->listing($v, 'B', now()->subDays(8));
        $this->lowerWindow($v, 2, 2);
        $this->startLowerWindow();
        $this->api($this->owner($v), 'GET', "/{$v->id}/listings")->assertOk();
        $this->assertSame(2, $v->listings()->where('status', 'published')->count());

        $waiting = $this->listing($v, 'Waiting', null, 'pending');
        $mod = $this->makeUser(['moderator']);
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/listings/{$waiting->id}/approve")->assertStatus(409)->assertJsonPath('error.code', 'quota_exceeded');
        $draft = $this->listing($v, 'Draft2', null, 'draft');
        $this->api($this->owner($v), 'POST', "/{$v->id}/listings/{$draft->id}/submit")->assertStatus(409)->assertJsonPath('error.code', 'quota_exceeded');
    }

    // ---- paused items: editable, resume rules ------------------------------

    private function pausedListing(): array
    {
        $v = $this->vendor();
        $keep = $this->listing($v, 'Keep', now()->subDays(20));
        $paused = $this->listing($v, 'Paused', now()->subDays(2));
        $this->lowerWindow($v, 1, 2);
        $this->startLowerWindow();
        $this->api($this->owner($v), 'GET', "/{$v->id}/listings")->assertOk();
        $this->assertSame('paused', $paused->fresh()->status);

        return [$v, $keep, $paused];
    }

    public function test_a_paused_listing_stays_editable_but_a_resume_needs_a_free_slot(): void
    {
        [$v, $keep, $paused] = $this->pausedListing();
        $o = $this->owner($v);

        $this->api($o, 'PUT', "/{$v->id}/listings/{$paused->id}", ['title' => 'Paused but improved'])->assertOk()->assertJsonPath('data.status', 'paused')->assertJsonPath('data.paused.edited', true);
        $this->assertSame('Paused but improved', $paused->fresh()->title);

        // The plan is full (1 of 1): cannot resume.
        $this->api($o, 'POST', "/{$v->id}/listings/{$paused->id}/resume")->assertStatus(409)->assertJsonPath('error.code', 'quota_exceeded');
        $this->assertSame('paused', $paused->fresh()->status);

        // Free the slot (archive the live one) -> the edited listing goes back to REVIEW, not straight live.
        $this->api($o, 'POST', "/{$v->id}/listings/{$keep->id}/archive")->assertOk();
        $this->api($o, 'POST', "/{$v->id}/listings/{$paused->id}/resume")->assertOk()->assertJsonPath('data.status', 'pending');
        $this->getJson("/api/v1/marketplace/listings/{$paused->slug}")->assertNotFound();
    }

    public function test_an_unedited_paused_listing_goes_straight_back_live_when_there_is_room(): void
    {
        [$v, $keep, $paused] = $this->pausedListing();
        $o = $this->owner($v);
        $this->api($o, 'POST', "/{$v->id}/listings/{$keep->id}/archive")->assertOk();
        $this->api($o, 'POST', "/{$v->id}/listings/{$paused->id}/resume")->assertOk()->assertJsonPath('data.status', 'published');
        $paused->refresh();
        $this->assertNull($paused->paused_at);
        $this->getJson("/api/v1/marketplace/listings/{$paused->slug}")->assertOk();
        $this->api($o, 'POST', "/{$v->id}/listings/{$paused->id}/resume")->assertStatus(409); // no longer paused
    }

    public function test_resume_is_blocked_by_suspension_expired_plan_archived_category_and_other_businesses(): void
    {
        [$v, $keep, $paused] = $this->pausedListing();
        $o = $this->owner($v);
        $this->api($o, 'POST', "/{$v->id}/listings/{$keep->id}/archive")->assertOk();

        $stranger = $this->makeUser(['user']);
        $this->api($stranger, 'POST', "/{$v->id}/listings/{$paused->id}/resume")->assertNotFound();
        $otherV = $this->vendor($stranger);
        $this->api($stranger, 'POST', "/{$otherV->id}/listings/{$paused->id}/resume")->assertNotFound(); // scoped binding: not their listing

        CatalogCategory::whereKey($paused->category_id)->update(['archived_at' => now()]);
        $this->api($o, 'POST', "/{$v->id}/listings/{$paused->id}/resume")->assertStatus(422)->assertJsonPath('error.code', 'category_unavailable');
        CatalogCategory::whereKey($paused->category_id)->update(['archived_at' => null]);

        VendorEntitlement::where('vendor_id', $v->id)->update(['ends_at' => now()->subHour()]);
        $this->api($o, 'POST', "/{$v->id}/listings/{$paused->id}/resume")->assertStatus(402)->assertJsonPath('error.code', 'no_active_plan');
        VendorEntitlement::where('vendor_id', $v->id)->where('starts_at', '<=', now())->update(['ends_at' => now()->addDays(20)]);

        $v->update(['status' => 'suspended']);
        $this->api($o, 'POST', "/{$v->id}/listings/{$paused->id}/resume")->assertStatus(403)->assertJsonPath('error.code', 'vendor_suspended');
        $this->assertSame('paused', $paused->fresh()->status);
    }

    public function test_banner_resume_rules_schedule_conflict_capacity_and_edit_while_paused(): void
    {
        $v = $this->vendor(null, 5, 2);
        $keep = $this->banner($v, 'keep', now()->subDays(20));
        $pausedB = $this->banner($v, 'paused', now()->subDays(2));
        $this->lowerWindow($v, 5, 1);
        $this->startLowerWindow();
        $o = $this->owner($v);
        $this->api($o, 'GET', "/{$v->id}/banners")->assertOk();
        $this->assertSame(['approved', 'paused'], [$keep->fresh()->status, $pausedB->fresh()->status]);

        $this->api($o, 'POST', "/{$v->id}/banners/{$pausedB->id}/resume")->assertStatus(409)->assertJsonPath('error.code', 'quota_exceeded'); // 1 of 1 in use
        $this->api($o, 'POST', "/{$v->id}/banners/{$keep->id}/withdraw")->assertOk();                                                             // frees the slot

        // Another business now holds the placement for part of that schedule -> conflict (id not revealed).
        $other = $this->vendor();
        $blocker = $this->banner($other, 'blocker', now()->subDays(1));
        $res = $this->api($o, 'POST', "/{$v->id}/banners/{$pausedB->id}/resume")->assertStatus(409)->assertJsonPath('error.code', 'banner_slot_conflict');
        $this->assertStringNotContainsString((string) $other->id, $res->getContent());
        $blocker->update(['status' => 'stopped']);

        // A paused banner can be edited in place; resuming it then needs review, and a past schedule is refused.
        $this->actingAs($o)->post("/api/v1/vendor/businesses/{$v->id}/banners/{$pausedB->id}", ['title' => 'Edited while paused'], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.status', 'paused');
        $this->assertTrue($pausedB->fresh()->edited_while_paused);
        $this->api($o, 'POST', "/{$v->id}/banners/{$pausedB->id}/resume")->assertOk()->assertJsonPath('data.status', 'pending');
        $this->assertNotContains($pausedB->id, collect($this->getJson('/api/v1/marketplace/banners?placement=home_top')->json('data'))->pluck('id')->all());

        $old = $this->banner($v, 'ends-soon', now()->subDays(50), 'paused', ['starts_at' => now()->subDays(30), 'ends_at' => now()->subDay()]);
        $this->api($o, 'POST', "/{$v->id}/banners/{$old->id}/resume")->assertStatus(422)->assertJsonPath('error.code', 'schedule_ended');
    }

    public function test_an_unedited_paused_banner_runs_again_when_everything_still_holds(): void
    {
        $v = $this->vendor(null, 5, 2);
        $keep = $this->banner($v, 'keep', now()->subDays(20));
        $pausedB = $this->banner($v, 'paused', now()->subDays(2), 'approved', ['starts_at' => now()->addDays(100), 'ends_at' => now()->addDays(110)]);
        $this->lowerWindow($v, 5, 1);
        $this->startLowerWindow();
        $o = $this->owner($v);
        $this->api($o, 'GET', "/{$v->id}/banners")->assertOk();
        $this->assertSame('paused', $pausedB->fresh()->status);
        $this->api($o, 'POST', "/{$v->id}/banners/{$keep->id}/withdraw")->assertOk();
        $this->api($o, 'POST', "/{$v->id}/banners/{$pausedB->id}/resume")->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertNull($pausedB->fresh()->paused_at);
    }

    // ---- sandbox plans ------------------------------------------------------

    public function test_buying_the_lite_sandbox_plan_schedules_a_lower_window_and_the_default_plan_is_unchanged(): void
    {
        $v = $this->vendor();
        foreach (['A', 'B', 'C'] as $i => $t) {
            $this->listing($v, $t, now()->subDays(9 - $i));
        }
        $o = $this->owner($v);

        $this->assertSame('vendor_30d', $this->api($o, 'POST', "/{$v->id}/billing/orders")->assertCreated()->json('data.plan'));
        MarketplaceOrder::query()->update(['status' => 'failed']); // let a second order be created
        $this->api($o, 'POST', "/{$v->id}/billing/orders", ['plan' => 'nope'])->assertStatus(422)->assertJsonPath('error.code', 'invalid_plan'); // a client error, not an outage
        $lite = $this->api($o, 'POST', "/{$v->id}/billing/orders", ['plan' => 'vendor_lite_30d'])->assertCreated();
        $this->assertSame('vendor_lite_30d', $lite->json('data.plan'));
        $plans = collect($this->api($o, 'GET', "/{$v->id}/billing")->json('data.plans'))->pluck('code')->all();
        $this->assertSame(['vendor_30d', 'vendor_lite_30d'], $plans);

        // Paid -> the purchase chains after the running window with Lite's limits (2 listings, 0 banners).
        $order = MarketplaceOrder::where('plan_id', MarketplacePlan::where('code', 'vendor_lite_30d')->value('id'))->first();
        $window = app(EntitlementService::class)->grantFromOrder($v, $o, $order, MarketplacePlan::where('code', 'vendor_lite_30d')->first());
        $this->assertSame([2, 0], [$window->listing_limit, $window->banner_limit]);
        $this->assertTrue($window->starts_at->isFuture());
        $t = $this->preview($v);
        $this->assertSame(['listings' => 2, 'banners' => 0], $t['to']);
        $this->assertSame(1, $t['listings']['will_pause']);
    }

    public function test_a_service_run_for_a_vendor_with_nothing_due_is_a_no_op(): void
    {
        $v = $this->vendor();
        $this->listing($v, 'A');
        $this->assertSame(['listings' => [], 'banners' => []], app(PlanTransitionService::class)->applyDueFor($v));
        $this->assertSame('published', $v->listings()->first()->status);
    }
}
