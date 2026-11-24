<?php

namespace Tests\Feature;

use App\Models\CatalogBanner;
use App\Models\CatalogBannerRevision;
use App\Models\CatalogCategory;
use App\Models\City;
use App\Models\Locality;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorEntitlement;
use Database\Seeders\MarketplaceCategorySeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Slice 8 — a vendor edits a banner; edits to a LIVE banner are staged as a revision for staff approval. */
class MarketplaceBannerEditTest extends ApiTestCase
{
    private Locality $domlur;

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.enabled' => true]);
        Storage::fake('local');
        $this->seed(MarketplaceCategorySeeder::class);
        $city = City::firstOrCreate(['slug' => 'bengaluru'], ['name' => 'Bengaluru', 'is_active' => true]);
        $this->domlur = Locality::firstOrCreate(['city_id' => $city->id, 'slug' => 'domlur'], ['name' => 'Domlur']);
    }

    private function vendor(User $owner, string $status = 'verified', string $plan = 'active', int $bannerLimit = 1): Vendor
    {
        $v = Vendor::create([
            'name' => 'Biz '.uniqid(), 'slug' => 'biz-'.uniqid(), 'category_id' => CatalogCategory::where('slug', 'pg-rentals')->value('id'),
            'city_id' => $this->domlur->city_id, 'locality_id' => $this->domlur->id, 'description' => 'A business', 'status' => $status,
            'submitted_at' => now()->subHours(5),
        ]);
        $v->members()->attach($owner->id, ['role' => 'owner']);
        $v->contact()->create(['phone' => '9811122233', 'email' => 'owner@biz.example', 'consent_at' => now()]);
        if ($plan !== 'none') {
            VendorEntitlement::create([
                'vendor_id' => $v->id, 'status' => 'active', 'source' => 'test',
                'starts_at' => $plan === 'expired' ? now()->subDays(40) : now()->subDay(), 'ends_at' => $plan === 'expired' ? now()->subDays(10) : now()->addDays(29),
                'listing_limit' => 5, 'banner_limit' => $bannerLimit,
            ]);
        }

        return $v;
    }

    private function live(Vendor $v, array $over = []): CatalogBanner
    {
        Storage::disk('local')->put("banners/{$v->id}/live.jpg", 'live-bytes');

        return CatalogBanner::create($over + [
            'vendor_id' => $v->id, 'title' => 'Live sale', 'alt_text' => 'A live sale banner', 'image_path' => "banners/{$v->id}/live.jpg",
            'image_mime' => 'image/jpeg', 'target_url' => 'https://shop.example.com/offer', 'placement' => 'home_top',
            'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(10), 'status' => 'approved', 'submitted_at' => now()->subDays(2),
        ]);
    }

    private function edit(User $u, Vendor $v, CatalogBanner $b, array $fields)
    {
        return $this->actingAs($u)->post("/api/v1/vendor/businesses/{$v->id}/banners/{$b->id}", $fields, ['Accept' => 'application/json']);
    }

    private function listBanner(User $u, Vendor $v, CatalogBanner $b): array
    {
        return collect($this->actingAs($u)->getJson("/api/v1/vendor/businesses/{$v->id}/banners")->assertOk()->json('data'))->firstWhere('id', $b->id);
    }

    private function publicIds(): array
    {
        return collect($this->getJson('/api/v1/marketplace/banners?placement=home_top')->assertOk()->json('data'))->pluck('id')->all();
    }

    // ---- editing a live banner ---------------------------------------------

    public function test_editing_a_live_banner_creates_a_pending_revision_and_the_live_banner_is_untouched(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $b = $this->live($v);

        $res = $this->edit($o, $v, $b, [
            'title' => 'New headline', 'alt_text' => 'Brand new alt text', 'target_url' => 'https://shop.example.com/new',
            'starts_at' => now()->addDay()->toIso8601String(), 'ends_at' => now()->addDays(20)->toIso8601String(),
            'image' => UploadedFile::fake()->image('new.jpg', 970, 90),
        ])->assertOk();
        $res->assertJsonPath('data.revision_pending', true)->assertJsonPath('data.title', 'Live sale')->assertJsonPath('data.revision.status', 'pending')
            ->assertJsonPath('data.revision.title', 'New headline');

        $b->refresh();
        $this->assertSame(['Live sale', 'A live sale banner', 'https://shop.example.com/offer', 'approved'], [$b->title, $b->alt_text, $b->target_url, $b->status]);
        $this->assertSame("banners/{$v->id}/live.jpg", $b->image_path);
        $rev = $b->revisions()->first();
        $this->assertSame('pending', $rev->status);
        $this->assertSame($b->id, (int) $rev->pending_for);
        $this->assertNotNull($rev->image_path);
        Storage::disk('local')->assertExists($rev->image_path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'marketplace.banner_revision_submitted', 'user_id' => $o->id]);

        // The public strip still shows the approved banner with its OLD content.
        $pub = collect($this->getJson('/api/v1/marketplace/banners?placement=home_top')->json('data'))->firstWhere('id', $b->id);
        $this->assertSame('Live sale', $pub['title']);
    }

    public function test_a_repeat_edit_replaces_the_waiting_revision_there_is_only_ever_one(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $b = $this->live($v);
        $this->edit($o, $v, $b, ['title' => 'First idea', 'image' => UploadedFile::fake()->image('1.jpg', 970, 90)])->assertOk();
        $firstImage = $b->revisions()->first()->image_path;
        $this->edit($o, $v, $b, ['title' => 'Second idea', 'image' => UploadedFile::fake()->image('2.jpg', 970, 90)])->assertOk();

        $this->assertSame(1, $b->revisions()->count());
        $rev = $b->revisions()->first();
        $this->assertSame('Second idea', $rev->title);
        Storage::disk('local')->assertMissing($firstImage); // replaced artwork is deleted, not orphaned
        Storage::disk('local')->assertExists($rev->image_path);
    }

    public function test_the_same_validation_as_a_new_banner_applies(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $b = $this->live($v);

        $this->edit($o, $v, $b, ['alt_text' => 'abc'])->assertStatus(422);
        $this->edit($o, $v, $b, ['target_url' => 'http://insecure.example.com'])->assertStatus(422);
        $this->edit($o, $v, $b, ['target_url' => 'https://wa.me/919999999999'])->assertStatus(422);
        $this->edit($o, $v, $b, ['target_url' => 'https://127.0.0.1/x'])->assertStatus(422);
        $this->edit($o, $v, $b, ['image' => UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf')])->assertStatus(422);
        $this->edit($o, $v, $b, ['image' => UploadedFile::fake()->image('square.jpg', 800, 800)])->assertStatus(422);      // not a wide strip
        $this->edit($o, $v, $b, ['image' => UploadedFile::fake()->image('big.jpg', 970, 90)->size(4096)])->assertStatus(422);
        $this->edit($o, $v, $b, ['ends_at' => now()->subDay()->toIso8601String()])->assertStatus(422);                     // already past
        $this->edit($o, $v, $b, ['starts_at' => now()->toIso8601String(), 'ends_at' => now()->addDays(120)->toIso8601String()])->assertStatus(422); // > 90 days
        $this->assertSame(0, $b->revisions()->count());
    }

    public function test_an_edit_that_changes_nothing_is_refused(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $b = $this->live($v);
        $this->edit($o, $v, $b, ['title' => 'Live sale'])->assertStatus(422)->assertJsonPath('error.code', 'no_changes');
    }

    public function test_a_schedule_that_collides_with_another_approved_banner_is_refused_on_the_server(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $b = $this->live($v, ['starts_at' => now()->subDay(), 'ends_at' => now()->addDays(5)]);
        $other = $this->vendor($this->makeUser(['user']));
        $this->live($other, ['starts_at' => now()->addDays(10), 'ends_at' => now()->addDays(20)]);

        $res = $this->edit($o, $v, $b, ['ends_at' => now()->addDays(12)->toIso8601String()])->assertStatus(409)->assertJsonPath('error.code', 'banner_slot_conflict');
        $this->assertStringNotContainsString((string) $other->id, $res->getContent()); // another business is not identified to this vendor
        $this->edit($o, $v, $b, ['ends_at' => now()->addDays(8)->toIso8601String()])->assertOk();
    }

    public function test_suspension_plan_and_unverified_rules_are_enforced(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o, 'suspended');
        $b = $this->live($v);
        $this->edit($o, $v, $b, ['title' => 'While suspended'])->assertStatus(403)->assertJsonPath('error.code', 'vendor_suspended');

        $o2 = $this->makeUser(['user']);
        $v2 = $this->vendor($o2, 'verified', 'expired');
        $b2 = $this->live($v2);
        $this->edit($o2, $v2, $b2, ['title' => 'Plan ended'])->assertStatus(402)->assertJsonPath('error.code', 'no_active_plan');

        $o3 = $this->makeUser(['user']);
        $v3 = $this->vendor($o3, 'rejected');
        $b3 = $this->live($v3);
        $this->edit($o3, $v3, $b3, ['title' => 'Not verified'])->assertStatus(403)->assertJsonPath('error.code', 'vendor_not_verified');

        $this->assertSame(0, CatalogBannerRevision::count());
    }

    public function test_the_plan_limit_is_unchanged_by_editing_a_live_banner(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o, 'verified', 'active', 1); // limit 1, and that slot is already in use by the live banner
        $b = $this->live($v);
        $this->edit($o, $v, $b, ['title' => 'Edit at the limit'])->assertOk();
        $this->assertSame(1, $v->banners()->where('status', 'approved')->count());
        // A NEW banner still cannot take a second slot.
        $this->actingAs($o)->post("/api/v1/vendor/businesses/{$v->id}/banners", [
            'title' => 'Second', 'alt_text' => 'A second banner', 'target_url' => 'https://shop.example.com/2',
            'starts_at' => now()->addDays(30)->toIso8601String(), 'ends_at' => now()->addDays(40)->toIso8601String(),
            'image' => UploadedFile::fake()->image('s.jpg', 970, 90),
        ], ['Accept' => 'application/json'])->assertCreated();
        $second = $v->banners()->where('title', 'Second')->first();
        $this->actingAs($o)->postJson("/api/v1/vendor/businesses/{$v->id}/banners/{$second->id}/submit")->assertStatus(409)->assertJsonPath('error.code', 'quota_exceeded');
    }

    public function test_drafts_and_rejected_banners_still_edit_in_place_and_pending_or_stopped_are_locked(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $draft = $this->live($v, ['status' => 'draft']);
        $this->edit($o, $v, $draft, ['title' => 'Draft edit'])->assertOk();
        $this->assertSame('Draft edit', $draft->fresh()->title);
        $this->assertSame(0, $draft->revisions()->count());

        $rej = $this->live($v, ['status' => 'rejected', 'review_reason' => 'Blurry']);
        $this->edit($o, $v, $rej, ['title' => 'Fixed up'])->assertOk()->assertJsonPath('data.status', 'draft');

        foreach (['pending', 'stopped'] as $s) {
            $this->edit($o, $v, $this->live($v, ['status' => $s]), ['title' => 'Locked now'])->assertStatus(409);
        }
    }

    // ---- staff approval ----------------------------------------------------

    private function stageEdit(User $o, Vendor $v, CatalogBanner $b, array $over = []): CatalogBannerRevision
    {
        $this->edit($o, $v, $b, $over + ['title' => 'Edited headline', 'alt_text' => 'Edited alt text', 'target_url' => 'https://shop.example.com/edited', 'image' => UploadedFile::fake()->image('e.jpg', 970, 90)])->assertOk();

        return $b->revisions()->latest('id')->first();
    }

    public function test_staff_see_the_change_in_the_queue_and_approving_publishes_it(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $b = $this->live($v);
        $oldImage = $b->image_path;
        $rev = $this->stageEdit($o, $v, $b, ['starts_at' => now()->addHours(2)->toIso8601String(), 'ends_at' => now()->addDays(30)->toIso8601String()]);
        $newImage = $rev->image_path;
        $mod = $this->makeUser(['moderator']);

        $queue = collect($this->actingAs($mod)->getJson('/api/v1/admin/marketplace/banners/queue')->assertOk()->json('data'));
        $item = $queue->firstWhere('kind', 'revision');
        $this->assertSame($rev->id, $item['id']);
        $this->assertSame($b->id, $item['banner_id']);
        $this->assertSame('Edited headline', $item['title']);
        $this->assertSame('Live sale', $item['current']['title']);
        $this->assertTrue($item['current']['replaces_artwork']);
        $this->assertStringNotContainsString($newImage, json_encode($item)); // storage path never serialised
        $this->actingAs($mod)->get("/api/v1/admin/marketplace/banner-revisions/{$rev->id}/image")->assertOk();

        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/banner-revisions/{$rev->id}/approve")->assertOk();
        $b->refresh();
        $this->assertSame(['Edited headline', 'Edited alt text', 'https://shop.example.com/edited', 'approved'], [$b->title, $b->alt_text, $b->target_url, $b->status]);
        $this->assertSame($newImage, $b->image_path);
        Storage::disk('local')->assertExists($newImage);
        Storage::disk('local')->assertMissing($oldImage);
        $rev->refresh();
        $this->assertSame(['approved', null], [$rev->status, $rev->pending_for]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'marketplace.banner_revision_approved', 'user_id' => $mod->id]);
        $this->assertArrayNotHasKey('revision', $this->listBanner($o, $v, $b)); // nothing waiting any more
    }

    public function test_the_last_approved_version_stays_visible_while_the_change_waits(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $b = $this->live($v);
        $this->assertContains($b->id, $this->publicIds());
        $this->stageEdit($o, $v, $b);
        $this->assertContains($b->id, $this->publicIds());                                  // still shown
        $pub = collect($this->getJson('/api/v1/marketplace/banners?placement=home_top')->json('data'))->firstWhere('id', $b->id);
        $this->assertSame('Live sale', $pub['title']);
        $this->getJson("/api/v1/marketplace/banners/{$b->id}/image")->assertOk();          // old artwork still served
    }

    public function test_rejecting_keeps_the_live_banner_shows_the_reason_and_the_vendor_can_correct_and_resubmit(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $b = $this->live($v);
        $rev = $this->stageEdit($o, $v, $b, ['title' => 'Buy now!!! call 9876543210']);
        $mod = $this->makeUser(['moderator']);

        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/banner-revisions/{$rev->id}/reject", [])->assertStatus(422); // reason required
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/banner-revisions/{$rev->id}/reject", ['reason' => 'Remove the phone number from the headline'])->assertOk();

        $this->assertSame('Live sale', $b->fresh()->title);                      // live banner unchanged
        $this->assertContains($b->id, $this->publicIds());
        $row = $this->listBanner($o, $v, $b);
        $this->assertSame('rejected', $row['revision']['status']);
        $this->assertSame('Remove the phone number from the headline', $row['revision']['review_reason']);
        $this->assertSame('Buy now!!! call 9876543210', $row['revision']['title']);   // vendor sees what they sent
        $this->assertDatabaseHas('audit_logs', ['action' => 'marketplace.banner_revision_rejected', 'user_id' => $mod->id]);

        // Correct and resubmit: starts from the rejected values (artwork carries over), becomes a fresh pending revision.
        $rejectedImage = $rev->fresh()->image_path;
        $this->assertNotNull($rejectedImage);
        $this->edit($o, $v, $b, ['title' => 'Buy now, big savings'])->assertOk()->assertJsonPath('data.revision.status', 'pending');
        $new = $b->revisions()->where('status', 'pending')->first();
        $this->assertSame('Buy now, big savings', $new->title);
        $this->assertSame('Edited alt text', $new->alt_text);                    // carried from the rejected edit
        $this->assertSame($rejectedImage, $new->image_path);                     // artwork moved, not lost
        $this->assertNull($rev->fresh()->image_path);                            // one owner per file
        Storage::disk('local')->assertExists($rejectedImage);

        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/banner-revisions/{$new->id}/approve")->assertOk();
        $this->assertSame('Buy now, big savings', $b->fresh()->title);
        $this->assertSame($rejectedImage, $b->fresh()->image_path);
    }

    public function test_approval_re_checks_placement_conflicts_and_a_second_decision_is_refused(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $b = $this->live($v, ['starts_at' => now()->subDay(), 'ends_at' => now()->addDays(5)]);
        $rev = $this->stageEdit($o, $v, $b, ['ends_at' => now()->addDays(12)->toIso8601String()]);
        // Another business gets an overlapping approved banner AFTER the edit was filed.
        $other = $this->vendor($this->makeUser(['user']));
        $blocker = $this->live($other, ['starts_at' => now()->addDays(8), 'ends_at' => now()->addDays(20)]);
        $mod = $this->makeUser(['moderator']);

        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/banner-revisions/{$rev->id}/approve")->assertStatus(409)->assertJsonPath('error.code', 'banner_slot_conflict');
        $this->assertSame('Live sale', $b->fresh()->title);
        $this->assertSame('pending', $rev->fresh()->status);

        $blocker->update(['status' => 'stopped']);
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/banner-revisions/{$rev->id}/approve")->assertOk();
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/banner-revisions/{$rev->id}/approve")->assertStatus(409);
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/banner-revisions/{$rev->id}/reject", ['reason' => 'Too late now'])->assertStatus(409);
    }

    public function test_a_member_of_the_business_cannot_approve_their_own_change_and_only_content_reviewers_can(): void
    {
        $o = $this->makeUser(['moderator']);   // a moderator who is also this business's owner
        $v = $this->vendor($o);
        $b = $this->live($v);
        $rev = $this->stageEdit($o, $v, $b);
        $this->actingAs($o)->postJson("/api/v1/admin/marketplace/banner-revisions/{$rev->id}/approve")->assertStatus(403)->assertJsonPath('error.code', 'conflict_of_interest');
        $this->actingAs($o)->postJson("/api/v1/admin/marketplace/banner-revisions/{$rev->id}/reject", ['reason' => 'Rejecting my own'])->assertStatus(403);

        foreach (['user', 'support', 'billing'] as $role) {
            $u = $this->makeUser([$role]);
            $this->actingAs($u)->postJson("/api/v1/admin/marketplace/banner-revisions/{$rev->id}/approve")->assertForbidden();
            $this->actingAs($u)->get("/api/v1/admin/marketplace/banner-revisions/{$rev->id}/image")->assertForbidden();
        }
        $this->assertSame('pending', $rev->fresh()->status);
    }

    public function test_ending_or_stopping_the_banner_closes_the_waiting_change(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $b = $this->live($v);
        $rev = $this->stageEdit($o, $v, $b);
        $path = $rev->image_path;
        $this->actingAs($this->makeUser(['moderator']))->postJson("/api/v1/admin/marketplace/banners/{$b->id}/stop", ['reason' => 'Policy breach'])->assertOk();
        $this->assertSame(['withdrawn', null], [$rev->fresh()->status, $rev->fresh()->pending_for]);
        Storage::disk('local')->assertMissing($path);

        $b2 = $this->live($v);
        $rev2 = $this->stageEdit($o, $v, $b2);
        $this->actingAs($o)->postJson("/api/v1/vendor/businesses/{$v->id}/banners/{$b2->id}/withdraw")->assertOk();
        $this->assertSame('withdrawn', $rev2->fresh()->status);
    }

    public function test_the_vendor_can_withdraw_a_waiting_change_and_the_live_banner_carries_on(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $b = $this->live($v);
        $rev = $this->stageEdit($o, $v, $b);
        $path = $rev->image_path;
        $this->actingAs($o)->postJson("/api/v1/vendor/businesses/{$v->id}/banners/{$b->id}/revision/withdraw")->assertOk();
        $this->assertSame('withdrawn', $rev->fresh()->status);
        Storage::disk('local')->assertMissing($path);
        $this->assertSame('approved', $b->fresh()->status);
        $this->actingAs($o)->postJson("/api/v1/vendor/businesses/{$v->id}/banners/{$b->id}/revision/withdraw")->assertStatus(409);
        $this->edit($o, $v, $b, ['title' => 'Try again later'])->assertOk(); // a new one can follow
    }

    // ---- cross-vendor access -----------------------------------------------

    public function test_another_business_cannot_edit_see_withdraw_or_fetch_the_artwork_of_a_change(): void
    {
        $a = $this->makeUser(['user']);
        $va = $this->vendor($a);
        $ba = $this->live($va);
        $this->stageEdit($a, $va, $ba);

        $x = $this->makeUser(['user']);
        $vx = $this->vendor($x);
        // Their own vendor id with someone else's banner id (scoped binding) -> 404
        $this->edit($x, $vx, $ba, ['title' => 'Hijack'])->assertNotFound();
        $this->actingAs($x)->postJson("/api/v1/vendor/businesses/{$vx->id}/banners/{$ba->id}/revision/withdraw")->assertNotFound();
        $this->actingAs($x)->get("/api/v1/vendor/businesses/{$vx->id}/banners/{$ba->id}/revision/image")->assertNotFound();
        // Someone else's vendor id outright -> 404 too
        $this->edit($x, $va, $ba, ['title' => 'Hijack'])->assertNotFound();
        $this->actingAs($x)->get("/api/v1/vendor/businesses/{$va->id}/banners/{$ba->id}/revision/image")->assertNotFound();
        $this->actingAs($x)->getJson("/api/v1/vendor/businesses/{$va->id}/banners")->assertNotFound();
        foreach (['moderator', 'super_admin'] as $role) { // staff are not portal members
            $this->edit($this->makeUser([$role]), $va, $ba, ['title' => 'Staff hijack'])->assertNotFound();
        }
        $this->assertSame(1, $ba->revisions()->count());
        $this->assertSame('Edited headline', $ba->revisions()->first()->title);

        // A's owner sees only their own revision in their own list; B's list never mentions it.
        $this->assertArrayHasKey('revision', $this->listBanner($a, $va, $ba));
        $this->assertSame([], $this->actingAs($x)->getJson("/api/v1/vendor/businesses/{$vx->id}/banners")->json('data'));
    }
}
