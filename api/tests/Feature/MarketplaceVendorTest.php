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
use Database\Seeders\MarketplaceCategorySeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Slice 2 — vendors, the vendor portal, staff review queues and separate staff permissions.
 */
class MarketplaceVendorTest extends ApiTestCase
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

    // ---- helpers -----------------------------------------------------------

    /** A business owned by $owner. Plan: 'active' (default), 'expired', or 'none' (unpaid). */
    private function vendor(User $owner, string $status = 'verified', string $plan = 'active', array $limits = []): Vendor
    {
        $v = Vendor::create([
            'name' => 'Biz '.uniqid(), 'slug' => 'biz-'.uniqid(),
            'category_id' => CatalogCategory::where('slug', 'pg-rentals')->value('id'),
            'city_id' => $this->domlur->city_id, 'locality_id' => $this->domlur->id,
            'description' => 'A business', 'status' => $status,
            'submitted_at' => $status === 'draft' ? null : now()->subHours(5),
        ]);
        $v->members()->attach($owner->id, ['role' => 'owner']);
        $v->contact()->create(['phone' => '9811122233', 'email' => 'owner@biz.example', 'consent_at' => now()]);

        if ($plan !== 'none') {
            VendorEntitlement::create($limits + [
                'vendor_id' => $v->id, 'status' => 'active', 'source' => 'test',
                'starts_at' => $plan === 'expired' ? now()->subDays(40) : now()->subDay(),
                'ends_at' => $plan === 'expired' ? now()->subDays(10) : now()->addDays(29),
                'listing_limit' => 5, 'banner_limit' => 1,
            ]);
        }

        return $v;
    }

    private function listing(Vendor $v, string $status = 'draft', array $over = []): CatalogListing
    {
        static $n = 0;
        $n++;

        return CatalogListing::create($over + [
            'vendor_id' => $v->id, 'category_id' => CatalogCategory::where('slug', 'pg-rentals')->value('id'),
            'city_id' => $v->city_id, 'locality_id' => $v->locality_id, 'title' => "Vendor listing $n",
            'slug' => "vendor-listing-$n-".uniqid(), 'summary' => "Summary $n", 'attributes' => ['sharing' => 'Single'],
            'status' => $status, 'submitted_at' => $status === 'pending' ? now()->subHours(3) : null,
            'published_at' => $status === 'published' ? now()->subDay() : null,
        ]);
    }

    private function banner(Vendor $v, string $status = 'draft', array $over = []): CatalogBanner
    {
        Storage::disk('local')->put("banners/{$v->id}/x.jpg", 'fake-bytes');

        return CatalogBanner::create($over + [
            'vendor_id' => $v->id, 'title' => 'Sale', 'alt_text' => 'A sale banner', 'image_path' => "banners/{$v->id}/x.jpg",
            'image_mime' => 'image/jpeg', 'target_url' => 'https://shop.example.com/offer', 'placement' => 'home_top',
            'starts_at' => now()->subHour(), 'ends_at' => now()->addDays(10), 'status' => $status,
            'submitted_at' => $status === 'pending' ? now()->subHours(2) : null,
        ]);
    }

    private function staff(string $role): User
    {
        return $this->makeUser([$role]);
    }

    private function publicCount(string $slug): int
    {
        return collect($this->getJson('/api/v1/marketplace/categories')->assertOk()->json('data'))->firstWhere('slug', $slug)['listing_count'];
    }

    // ---- flag --------------------------------------------------------------

    public function test_flag_off_hides_vendor_staff_and_banner_routes(): void
    {
        config(['marketplace.enabled' => false]);
        $user = $this->makeUser(['user']);
        $mod = $this->staff('moderator');

        $this->actingAs($user)->getJson('/api/v1/vendor/businesses')->assertNotFound();
        $this->actingAs($mod)->getJson('/api/v1/admin/marketplace/vendors')->assertNotFound();
        $this->getJson('/api/v1/marketplace/banners')->assertNotFound();
    }

    // ---- onboarding --------------------------------------------------------

    public function test_a_user_can_onboard_a_business_and_becomes_its_owner(): void
    {
        $user = $this->makeUser(['user']);

        $res = $this->actingAs($user)->postJson('/api/v1/vendor/businesses', [
            'name' => 'Lotus Stays', 'category' => 'pg-rentals', 'locality_id' => $this->domlur->id,
            'description' => 'Friendly PG', 'phone' => '98111 22233', 'email' => 'hello@lotus.example', 'consent' => true,
        ])->assertCreated();

        $res->assertJsonPath('data.vendor.status', 'draft')->assertJsonPath('data.plan.state', 'unpaid');
        $vendor = Vendor::first();
        $this->assertSame('owner', $vendor->members()->first()->pivot->role);
        $this->assertSame($user->id, $vendor->members()->first()->id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'marketplace.vendor_created']);
    }

    public function test_onboarding_validation(): void
    {
        $user = $this->makeUser(['user']);
        $ok = ['name' => 'Biz', 'category' => 'pg-rentals', 'locality_id' => $this->domlur->id, 'phone' => '9811122233', 'consent' => true];

        $this->actingAs($user)->postJson('/api/v1/vendor/businesses', array_merge($ok, ['consent' => false]))->assertStatus(422);
        $this->actingAs($user)->postJson('/api/v1/vendor/businesses', array_merge($ok, ['category' => 'nope']))->assertStatus(422);
        $this->actingAs($user)->postJson('/api/v1/vendor/businesses', array_merge($ok, ['phone' => null]))->assertStatus(422); // needs phone OR email
        $this->actingAs($user)->postJson('/api/v1/vendor/businesses', array_merge($ok, ['phone' => 'abc']))->assertStatus(422);

        // an archived category cannot be chosen
        CatalogCategory::where('slug', 'salons-spas')->update(['archived_at' => now()]);
        $this->actingAs($user)->postJson('/api/v1/vendor/businesses', array_merge($ok, ['category' => 'salons-spas']))->assertStatus(422);

        $this->assertSame(0, Vendor::count());
    }

    public function test_one_account_can_only_create_a_few_businesses(): void
    {
        $user = $this->makeUser(['user']);
        foreach (range(1, 3) as $i) {
            $this->vendor($user, 'draft', 'none');
        }

        $this->actingAs($user)->postJson('/api/v1/vendor/businesses', [
            'name' => 'One too many', 'category' => 'pg-rentals', 'locality_id' => $this->domlur->id, 'phone' => '9811122233', 'consent' => true,
        ])->assertStatus(422)->assertJsonPath('error.code', 'too_many_businesses');
    }

    public function test_guest_cannot_use_the_vendor_portal(): void
    {
        $this->getJson('/api/v1/vendor/businesses')->assertUnauthorized();
        $this->postJson('/api/v1/vendor/businesses', [])->assertUnauthorized();
    }

    // ---- ISOLATION: vendors see only their own records --------------------

    public function test_a_vendor_only_lists_its_own_businesses(): void
    {
        $a = $this->makeUser(['user']);
        $b = $this->makeUser(['user']);
        $va = $this->vendor($a);
        $this->vendor($b);

        $ids = collect($this->actingAs($a)->getJson('/api/v1/vendor/businesses')->assertOk()->json('data'))->pluck('id');
        $this->assertSame([$va->id], $ids->all());
    }

    public function test_another_vendors_business_and_records_are_404_never_403(): void
    {
        $a = $this->makeUser(['user']);
        $b = $this->makeUser(['user']);
        $va = $this->vendor($a);
        $la = $this->listing($va, 'published');
        $ba = $this->banner($va, 'approved');
        $vb = $this->vendor($b);

        $this->actingAs($b);
        // the other business itself
        $this->getJson("/api/v1/vendor/businesses/{$va->id}")->assertNotFound();
        $this->putJson("/api/v1/vendor/businesses/{$va->id}", ['name' => 'Hijacked'])->assertNotFound();
        $this->postJson("/api/v1/vendor/businesses/{$va->id}/submit")->assertNotFound();
        $this->getJson("/api/v1/vendor/businesses/{$va->id}/listings")->assertNotFound();
        $this->postJson("/api/v1/vendor/businesses/{$va->id}/listings", ['category' => 'pg-rentals', 'title' => 'Mine now'])->assertNotFound();
        $this->getJson("/api/v1/vendor/businesses/{$va->id}/banners")->assertNotFound();
        $this->getJson("/api/v1/vendor/businesses/{$va->id}/banners/{$ba->id}/image")->assertNotFound();

        // A's record id smuggled under B's OWN vendor url (scoped bindings)
        $this->getJson("/api/v1/vendor/businesses/{$vb->id}/listings/{$la->id}")->assertNotFound();
        $this->putJson("/api/v1/vendor/businesses/{$vb->id}/listings/{$la->id}", ['title' => 'x'])->assertNotFound();
        $this->postJson("/api/v1/vendor/businesses/{$vb->id}/listings/{$la->id}/archive")->assertNotFound();
        $this->getJson("/api/v1/vendor/businesses/{$vb->id}/banners/{$ba->id}")->assertNotFound();
        $this->postJson("/api/v1/vendor/businesses/{$vb->id}/banners/{$ba->id}/withdraw")->assertNotFound();
        $this->deleteJson("/api/v1/vendor/businesses/{$vb->id}/banners/{$ba->id}")->assertNotFound();

        // nothing of A's changed
        $this->assertSame('published', $la->fresh()->status);
        $this->assertSame('approved', $ba->fresh()->status);
        $this->assertNotSame('Hijacked', $va->fresh()->name);
        // a non-existent business gives the SAME answer as someone else's (no existence leak)
        $this->getJson('/api/v1/vendor/businesses/999999')->assertNotFound();
    }

    public function test_staff_roles_do_not_grant_access_to_a_vendors_own_portal(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);

        foreach (['super_admin', 'moderator', 'support', 'billing'] as $role) {
            $this->actingAs($this->staff($role))->getJson("/api/v1/vendor/businesses/{$v->id}")->assertNotFound();
        }
    }

    // ---- private contact ---------------------------------------------------

    public function test_vendor_contact_is_private_to_the_owner_and_review_staff(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);

        $this->actingAs($owner)->getJson("/api/v1/vendor/businesses/{$v->id}")->assertJsonPath('data.vendor.contact.phone', '9811122233');
        $this->actingAs($this->staff('moderator'))->getJson("/api/v1/admin/marketplace/vendors/{$v->id}")->assertJsonPath('data.vendor.contact.phone', '9811122233');

        foreach (['support', 'billing'] as $role) {
            $json = $this->actingAs($this->staff($role))->getJson("/api/v1/admin/marketplace/vendors/{$v->id}")->assertOk()->json('data.vendor');
            $this->assertArrayNotHasKey('contact', $json, "$role must not see the vendor contact");
        }
    }

    public function test_no_public_marketplace_response_contains_vendor_contact_details(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $l = $this->listing($v, 'published');
        $this->banner($v, 'approved');

        $bodies = [
            $this->getJson('/api/v1/marketplace/categories')->getContent(),
            $this->getJson('/api/v1/marketplace/categories/pg-rentals')->getContent(),
            $this->getJson('/api/v1/marketplace/listings')->getContent(),
            $this->getJson("/api/v1/marketplace/listings/{$l->slug}")->getContent(),
            $this->getJson('/api/v1/marketplace/banners')->getContent(),
        ];
        foreach ($bodies as $body) {
            $this->assertStringNotContainsString('9811122233', $body);
            $this->assertStringNotContainsString('owner@biz.example', $body);
            $this->assertStringNotContainsString('"vendor_id"', $body);
        }
    }

    // ---- verification flow + permissions ----------------------------------

    public function test_submit_for_verification_then_moderator_verifies(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner, 'draft', 'none');

        $this->actingAs($owner)->postJson("/api/v1/vendor/businesses/{$v->id}/submit")->assertOk()->assertJsonPath('data.vendor.status', 'submitted');
        $this->actingAs($owner)->postJson("/api/v1/vendor/businesses/{$v->id}/submit")->assertStatus(409); // already submitted

        $mod = $this->staff('moderator');
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/verify")->assertOk()->assertJsonPath('data.status', 'verified');
        $this->assertSame($mod->id, $v->fresh()->reviewed_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'marketplace.vendor_verified', 'user_id' => $mod->id]);
        $this->assertDatabaseHas('notifications', ['user_id' => $owner->id, 'title' => 'Business verified']);
    }

    public function test_reject_needs_a_reason_and_vendor_can_resubmit(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner, 'submitted', 'none');
        $mod = $this->staff('moderator');

        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/reject", [])->assertStatus(422);
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/reject", ['reason' => 'Proof of business is missing.'])->assertOk();

        $this->actingAs($owner)->getJson("/api/v1/vendor/businesses/{$v->id}")
            ->assertJsonPath('data.vendor.status', 'rejected')->assertJsonPath('data.vendor.status_reason', 'Proof of business is missing.');

        $this->actingAs($owner)->postJson("/api/v1/vendor/businesses/{$v->id}/submit")->assertOk()->assertJsonPath('data.vendor.status', 'submitted');
    }

    public function test_only_moderators_and_super_admins_may_verify_but_not_billing_support_vendors_or_guests(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner, 'submitted', 'none');
        $url = "/api/v1/admin/marketplace/vendors/{$v->id}/verify";

        foreach (['billing', 'support', 'tenant', 'property_manager', 'user'] as $role) {
            $this->actingAs($this->staff($role))->postJson($url)->assertForbidden();
        }
        $this->actingAs($owner)->postJson($url)->assertForbidden(); // a vendor cannot verify itself
        $this->assertSame('submitted', $v->fresh()->status);

        $this->actingAs($this->staff('super_admin'))->postJson($url)->assertOk();
    }

    public function test_guests_get_401_on_staff_routes(): void
    {
        $this->getJson('/api/v1/admin/marketplace/vendors')->assertUnauthorized();
        $this->getJson('/api/v1/admin/marketplace/listings/queue')->assertUnauthorized();
        $this->postJson('/api/v1/admin/marketplace/vendors/1/entitlements', [])->assertUnauthorized();
    }

    public function test_permissions_are_exposed_on_me_and_are_distinct_per_staff_role(): void
    {
        $mod = $this->actingAs($this->staff('moderator'))->getJson('/api/v1/me')->assertOk()->json('data.permissions');
        $billing = $this->actingAs($this->staff('billing'))->getJson('/api/v1/me')->json('data.permissions');
        $support = $this->actingAs($this->staff('support'))->getJson('/api/v1/me')->json('data.permissions');
        $tenant = $this->actingAs($this->makeUser(['tenant']))->getJson('/api/v1/me')->json('data.permissions');
        $super = $this->actingAs($this->staff('super_admin'))->getJson('/api/v1/me')->json('data.permissions');

        $this->assertContains('marketplace.content.review', $mod);
        $this->assertNotContains('marketplace.billing.grant', $mod);
        $this->assertNotContains('marketplace.categories.manage', $mod);
        $this->assertContains('marketplace.billing.grant', $billing);
        $this->assertNotContains('marketplace.content.review', $billing);
        $this->assertNotContains('marketplace.vendors.review', $support);
        $this->assertContains('marketplace.vendors.view', $support);
        $this->assertSame([], $tenant);
        $this->assertEqualsCanonicalizing(config('permissions.known'), $super);
    }

    public function test_legacy_admin_area_is_unchanged_billing_and_support_are_not_legacy_admins(): void
    {
        $this->actingAs($this->staff('moderator'))->getJson('/api/v1/admin/users')->assertOk();
        $this->actingAs($this->staff('billing'))->getJson('/api/v1/admin/users')->assertForbidden();
        $this->actingAs($this->staff('support'))->getJson('/api/v1/admin/users')->assertForbidden();
    }

    // ---- plan states + quotas ---------------------------------------------

    public function test_plan_states_unpaid_active_expired_scheduled_and_renewed(): void
    {
        $o = $this->makeUser(['user']);

        $unpaid = $this->vendor($o, 'verified', 'none');
        $active = $this->vendor($o, 'verified', 'active');
        $expired = $this->vendor($o, 'verified', 'expired');
        $svc = app(\App\Services\Marketplace\EntitlementService::class);

        $this->assertSame('unpaid', $svc->state($unpaid));
        $this->assertSame('active', $svc->state($active));
        $this->assertSame('expired', $svc->state($expired));

        VendorEntitlement::create(['vendor_id' => $unpaid->id, 'status' => 'active', 'source' => 'test', 'starts_at' => now()->addDays(5), 'ends_at' => now()->addDays(35), 'listing_limit' => 5, 'banner_limit' => 1]);
        $this->assertSame('scheduled', $svc->state($unpaid->fresh()));

        // renewed: a second window chained after the first
        VendorEntitlement::create(['vendor_id' => $active->id, 'status' => 'active', 'source' => 'test', 'starts_at' => now()->addDays(29), 'ends_at' => now()->addDays(59), 'listing_limit' => 5, 'banner_limit' => 1]);
        $this->assertTrue($svc->summary($active)['has_renewed']);

        // a revoked entitlement never counts
        VendorEntitlement::where('vendor_id', $active->id)->update(['status' => 'revoked']);
        $this->assertSame('unpaid', $svc->state($active->fresh()));
    }

    public function test_unpaid_expired_and_unverified_vendors_cannot_submit_content(): void
    {
        $o = $this->makeUser(['user']);

        $unpaid = $this->vendor($o, 'verified', 'none');
        $expired = $this->vendor($o, 'verified', 'expired');
        $unverified = $this->vendor($o, 'submitted', 'active');

        $this->actingAs($o)->postJson("/api/v1/vendor/businesses/{$unpaid->id}/listings/{$this->listing($unpaid)->id}/submit")
            ->assertStatus(402)->assertJsonPath('error.code', 'no_active_plan');
        $this->actingAs($o)->postJson("/api/v1/vendor/businesses/{$expired->id}/listings/{$this->listing($expired)->id}/submit")
            ->assertStatus(402)->assertJsonPath('error.code', 'no_active_plan');
        $this->actingAs($o)->postJson("/api/v1/vendor/businesses/{$unverified->id}/listings/{$this->listing($unverified)->id}/submit")
            ->assertStatus(403)->assertJsonPath('error.code', 'vendor_not_verified');
        $this->actingAs($o)->postJson("/api/v1/vendor/businesses/{$unpaid->id}/banners/{$this->banner($unpaid)->id}/submit")->assertStatus(402);
    }

    public function test_unpaid_vendor_can_still_manage_profile_and_drafts(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o, 'verified', 'none');

        $this->actingAs($o)->putJson("/api/v1/vendor/businesses/{$v->id}", ['description' => 'Updated'])->assertOk();
        $id = $this->actingAs($o)->postJson("/api/v1/vendor/businesses/{$v->id}/listings", ['category' => 'pg-rentals', 'title' => 'Draft PG', 'attributes' => ['sharing' => 'Single']])
            ->assertCreated()->json('data.id');
        $this->actingAs($o)->putJson("/api/v1/vendor/businesses/{$v->id}/listings/{$id}", ['summary' => 'Edited'])->assertOk();
        $this->actingAs($o)->getJson("/api/v1/vendor/businesses/{$v->id}")->assertJsonPath('data.plan.state', 'unpaid');
    }

    public function test_listing_quota_five_live_slots_and_drafts_do_not_consume(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        foreach (range(1, 5) as $i) {
            $this->listing($v, 'published');
        }
        foreach (range(1, 3) as $i) {
            $this->listing($v, 'draft'); // drafts consume nothing
        }

        $summary = $this->actingAs($o)->getJson("/api/v1/vendor/businesses/{$v->id}")->json('data.plan');
        $this->assertSame(5, $summary['usage']['listings']);
        $this->assertSame(0, $summary['remaining']['listings']);

        $draft = $v->listings()->where('status', 'draft')->first();
        $this->actingAs($o)->postJson("/api/v1/vendor/businesses/{$v->id}/listings/{$draft->id}/submit")
            ->assertStatus(409)->assertJsonPath('error.code', 'quota_exceeded');
        $this->assertSame('draft', $draft->fresh()->status);

        // archiving a live listing frees a slot
        $live = $v->listings()->where('status', 'published')->first();
        $this->actingAs($o)->postJson("/api/v1/vendor/businesses/{$v->id}/listings/{$live->id}/archive")->assertOk();
        $this->actingAs($o)->postJson("/api/v1/vendor/businesses/{$v->id}/listings/{$draft->id}/submit")->assertOk();
    }

    public function test_queued_items_count_against_the_limit_at_submission(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o, 'verified', 'active', ['listing_limit' => 2]);
        $drafts = collect(range(1, 3))->map(fn () => $this->listing($v, 'draft'));

        $this->actingAs($o)->postJson("/api/v1/vendor/businesses/{$v->id}/listings/{$drafts[0]->id}/submit")->assertOk();
        $this->actingAs($o)->postJson("/api/v1/vendor/businesses/{$v->id}/listings/{$drafts[1]->id}/submit")->assertOk();
        $this->actingAs($o)->postJson("/api/v1/vendor/businesses/{$v->id}/listings/{$drafts[2]->id}/submit")->assertStatus(409)->assertJsonPath('error.code', 'quota_exceeded');
    }

    public function test_approval_refuses_when_no_slot_is_free_and_publishes_nothing(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o, 'verified', 'active', ['listing_limit' => 1]);
        $this->listing($v, 'published');
        $pending = $this->listing($v, 'pending');

        $this->actingAs($this->staff('moderator'))->postJson("/api/v1/admin/marketplace/listings/{$pending->id}/approve")
            ->assertStatus(409)->assertJsonPath('error.code', 'quota_exceeded');

        $this->assertSame('pending', $pending->fresh()->status);
        $this->assertSame(1, $v->listings()->where('status', 'published')->count());
    }

    public function test_the_last_slot_can_be_taken_only_once_when_two_approvals_race(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o, 'verified', 'active', ['listing_limit' => 1]);
        $a = $this->listing($v, 'pending');
        $b = $this->listing($v, 'pending');
        $mod = $this->staff('moderator');

        $first = $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/listings/{$a->id}/approve");
        $second = $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/listings/{$b->id}/approve");

        $this->assertSame([200, 409], [$first->status(), $second->status()]);
        $this->assertSame(1, $v->listings()->where('status', 'published')->count());
    }

    // ---- listing review ----------------------------------------------------

    public function test_approved_listing_appears_publicly_with_real_counts(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $l = $this->listing($v, 'pending');
        $this->assertSame(0, $this->publicCount('pg-rentals'));

        $this->actingAs($this->staff('moderator'))->postJson("/api/v1/admin/marketplace/listings/{$l->id}/approve")->assertOk()->assertJsonPath('data.status', 'published');

        $this->assertSame(1, $this->publicCount('pg-rentals'));
        $this->getJson("/api/v1/marketplace/listings/{$l->slug}")->assertOk()->assertJsonPath('data.title', $l->title);
        $this->assertDatabaseHas('audit_logs', ['action' => 'marketplace.listing_approved']);
        $this->assertDatabaseHas('notifications', ['user_id' => $o->id, 'title' => 'Listing approved']);
    }

    public function test_only_content_reviewers_can_approve_or_reject_listings(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $l = $this->listing($v, 'pending');

        foreach (['billing', 'support', 'user', 'tenant'] as $role) {
            $this->actingAs($this->staff($role))->postJson("/api/v1/admin/marketplace/listings/{$l->id}/approve")->assertForbidden();
            $this->actingAs($this->staff($role))->postJson("/api/v1/admin/marketplace/listings/{$l->id}/reject", ['reason' => 'Not good enough.'])->assertForbidden();
            $this->actingAs($this->staff($role))->getJson('/api/v1/admin/marketplace/listings/queue')->assertForbidden();
        }
        $this->actingAs($o)->postJson("/api/v1/admin/marketplace/listings/{$l->id}/approve")->assertForbidden(); // owner cannot self-approve
        $this->assertSame('pending', $l->fresh()->status);
        $this->assertSame(0, $this->publicCount('pg-rentals'));
    }

    public function test_reject_requires_a_reason_which_the_vendor_sees_and_can_fix_and_resubmit(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $l = $this->listing($v, 'pending');
        $mod = $this->staff('moderator');

        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/listings/{$l->id}/reject", [])->assertStatus(422);
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/listings/{$l->id}/reject", ['reason' => 'Remove the phone number from the text.'])->assertOk();

        $this->actingAs($o)->getJson("/api/v1/vendor/businesses/{$v->id}/listings/{$l->id}")
            ->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.review_reason', 'Remove the phone number from the text.');

        $this->actingAs($o)->putJson("/api/v1/vendor/businesses/{$v->id}/listings/{$l->id}", ['summary' => 'Cleaned up'])->assertOk()->assertJsonPath('data.status', 'draft');
        $this->actingAs($o)->postJson("/api/v1/vendor/businesses/{$v->id}/listings/{$l->id}/submit")->assertOk();
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/listings/{$l->id}/approve")->assertOk();
    }

    public function test_queue_is_oldest_first_with_age_and_contact_flags(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o, 'verified', 'active', ['listing_limit' => 10]);
        $newer = $this->listing($v, 'pending', ['submitted_at' => now()->subHours(2), 'title' => 'Newer']);
        $older = $this->listing($v, 'pending', ['submitted_at' => now()->subHours(30), 'title' => 'Older', 'summary' => 'Call me on +91 98111 22233 or mail me@x.com']);

        $queue = $this->actingAs($this->staff('moderator'))->getJson('/api/v1/admin/marketplace/listings/queue')->assertOk()->json('data');

        $this->assertSame(['Older', 'Newer'], collect($queue)->pluck('title')->all());
        $this->assertGreaterThanOrEqual(30, $queue[0]['age_hours']);
        $this->assertEqualsCanonicalizing(['phone_number', 'email_address'], $queue[0]['flags']);
        $this->assertSame([], $queue[1]['flags']);
        $this->assertSame('active', $queue[0]['vendor']['plan_state']);
        unset($newer, $older);
    }

    public function test_stopping_live_content_needs_the_stop_permission_and_a_reason(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $l = $this->listing($v, 'published');

        $this->actingAs($this->staff('billing'))->postJson("/api/v1/admin/marketplace/listings/{$l->id}/stop", ['reason' => 'Misleading claims.'])->assertForbidden();
        $this->actingAs($this->staff('moderator'))->postJson("/api/v1/admin/marketplace/listings/{$l->id}/stop", [])->assertStatus(422);
        $this->actingAs($this->staff('moderator'))->postJson("/api/v1/admin/marketplace/listings/{$l->id}/stop", ['reason' => 'Misleading claims.'])->assertOk();

        $this->assertSame(0, $this->publicCount('pg-rentals'));
        $this->actingAs($o)->getJson("/api/v1/vendor/businesses/{$v->id}/listings/{$l->id}")->assertJsonPath('data.review_reason', 'Misleading claims.');
        $this->assertDatabaseHas('audit_logs', ['action' => 'marketplace.listing_stopped']);
    }

    // ---- revisions ---------------------------------------------------------

    public function test_editing_live_content_creates_a_revision_and_the_public_keeps_the_approved_version(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $l = $this->listing($v, 'published', ['title' => 'Original title']);
        $mod = $this->staff('moderator');

        $this->actingAs($o)->putJson("/api/v1/vendor/businesses/{$v->id}/listings/{$l->id}", ['title' => 'Better title'])
            ->assertOk()->assertJsonPath('data.revision_pending', true);

        $this->getJson("/api/v1/marketplace/listings/{$l->slug}")->assertJsonPath('data.title', 'Original title'); // unchanged publicly
        $rev = $l->revisions()->first();
        $this->assertSame('pending', $rev->status);

        $queue = $this->actingAs($mod)->getJson('/api/v1/admin/marketplace/listings/queue')->json('data');
        $this->assertSame('revision', $queue[0]['kind']);

        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/listing-revisions/{$rev->id}/approve")->assertOk();
        $this->getJson("/api/v1/marketplace/listings/{$l->slug}")->assertJsonPath('data.title', 'Better title');
        $this->assertSame('published', $l->fresh()->status);
    }

    public function test_a_rejected_revision_leaves_the_live_listing_untouched(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $l = $this->listing($v, 'published', ['title' => 'Original title']);
        $this->actingAs($o)->putJson("/api/v1/vendor/businesses/{$v->id}/listings/{$l->id}", ['title' => 'Bad title'])->assertOk();
        $rev = $l->revisions()->first();

        $this->actingAs($this->staff('moderator'))->postJson("/api/v1/admin/marketplace/listing-revisions/{$rev->id}/reject", ['reason' => 'Misleading title.'])->assertOk();

        $this->getJson("/api/v1/marketplace/listings/{$l->slug}")->assertJsonPath('data.title', 'Original title');
        $this->assertSame('rejected', $rev->fresh()->status);
    }

    public function test_a_pending_listing_is_locked_and_an_archived_one_must_be_restored_first(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $pending = $this->listing($v, 'pending');
        $archived = $this->listing($v, 'archived');

        $this->actingAs($o)->putJson("/api/v1/vendor/businesses/{$v->id}/listings/{$pending->id}", ['title' => 'Edit during review'])->assertStatus(409);
        $this->actingAs($o)->putJson("/api/v1/vendor/businesses/{$v->id}/listings/{$archived->id}", ['title' => 'Edit archived'])->assertStatus(409);
        $this->actingAs($o)->postJson("/api/v1/vendor/businesses/{$v->id}/listings/{$archived->id}/restore")->assertOk()->assertJsonPath('data.status', 'draft');
    }

    // ---- suspension, expiry, renewal --------------------------------------

    public function test_suspending_a_vendor_hides_its_content_and_freezes_its_portal_and_reinstating_restores_it(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $l = $this->listing($v, 'published');
        $this->banner($v, 'approved');
        $mod = $this->staff('moderator');

        $preview = $this->actingAs($mod)->getJson("/api/v1/admin/marketplace/vendors/{$v->id}/suspension-preview")->assertOk()->json('data');
        $this->assertSame(1, $preview['live_listings_hidden']);
        $this->assertSame(1, $preview['live_banners_hidden']);
        $this->assertSame(1, $this->publicCount('pg-rentals'));

        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/suspend", [])->assertStatus(422);
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/suspend", ['reason' => 'Repeated complaints.'])
            ->assertOk()->assertJsonPath('data.hidden.listings', 1);

        $this->assertSame(0, $this->publicCount('pg-rentals'));
        $this->getJson("/api/v1/marketplace/listings/{$l->slug}")->assertNotFound();
        $this->assertSame([], $this->getJson('/api/v1/marketplace/banners')->json('data'));

        // read-only portal
        $this->actingAs($o)->getJson("/api/v1/vendor/businesses/{$v->id}")->assertOk()->assertJsonPath('data.vendor.status', 'suspended');
        $this->actingAs($o)->postJson("/api/v1/vendor/businesses/{$v->id}/listings", ['category' => 'pg-rentals', 'title' => 'New one'])->assertStatus(403)->assertJsonPath('error.code', 'vendor_suspended');
        $this->actingAs($o)->putJson("/api/v1/vendor/businesses/{$v->id}", ['name' => 'Renamed'])->assertStatus(403);

        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/reinstate")->assertOk();
        $this->assertSame(1, $this->publicCount('pg-rentals'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'marketplace.vendor_suspended']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'marketplace.vendor_reinstated']);
    }

    public function test_only_authorized_staff_can_suspend(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);

        foreach (['billing', 'support', 'user', 'property_manager'] as $role) {
            $this->actingAs($this->staff($role))->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/suspend", ['reason' => 'No authority here.'])->assertForbidden();
            $this->actingAs($this->staff($role))->getJson("/api/v1/admin/marketplace/vendors/{$v->id}/suspension-preview")->assertForbidden();
        }
        $this->actingAs($o)->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/suspend", ['reason' => 'Self suspend?'])->assertForbidden();
        $this->assertSame('verified', $v->fresh()->status);

        $this->actingAs($this->staff('super_admin'))->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/suspend", ['reason' => 'Policy breach confirmed.'])->assertOk();
    }

    public function test_content_pauses_at_subscription_expiry_and_a_renewal_restores_it(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $this->listing($v, 'published');
        $this->listing($v, 'published');
        $this->assertSame(2, $this->publicCount('pg-rentals'));

        // expiry boundary: the window is [starts_at, ends_at)
        VendorEntitlement::where('vendor_id', $v->id)->update(['ends_at' => now()->subSecond()]);
        $this->assertSame(0, $this->publicCount('pg-rentals'));
        $this->actingAs($o)->getJson("/api/v1/vendor/businesses/{$v->id}")->assertJsonPath('data.plan.state', 'expired');
        $this->assertSame(2, $v->listings()->where('status', 'published')->count()); // approved content is kept, only paused

        // billing staff renews (late renewal starts now)
        $this->actingAs($this->staff('billing'))->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/entitlements", ['reason' => 'Renewal confirmed offline.', 'days' => 30])->assertCreated();
        $this->assertSame(2, $this->publicCount('pg-rentals'));
        $this->actingAs($o)->getJson("/api/v1/vendor/businesses/{$v->id}")->assertJsonPath('data.plan.state', 'active')->assertJsonPath('data.plan.has_renewed', true);
    }

    public function test_early_renewal_chains_from_the_current_expiry(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $currentEnd = $v->entitlements()->first()->ends_at;

        $res = $this->actingAs($this->staff('billing'))->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/entitlements", ['reason' => 'Early renewal.', 'days' => 30])->assertCreated();

        $this->assertTrue(\Illuminate\Support\Carbon::parse($res->json('data.entitlement.starts_at'))->equalTo($currentEnd));
        $this->assertTrue(\Illuminate\Support\Carbon::parse($res->json('data.entitlement.ends_at'))->equalTo($currentEnd->copy()->addDays(30)));
    }

    // ---- billing separation ------------------------------------------------

    public function test_billing_grants_access_with_a_reason_and_it_is_audited(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o, 'verified', 'none');
        $billing = $this->staff('billing');

        $this->actingAs($billing)->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/entitlements", ['days' => 30])->assertStatus(422); // reason required
        $res = $this->actingAs($billing)->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/entitlements", [
            'reason' => 'Sandbox plan for pilot vendor.', 'days' => 30, 'listing_limit' => 5, 'banner_limit' => 1,
        ])->assertCreated();

        $res->assertJsonPath('data.plan.state', 'active')->assertJsonPath('data.entitlement.granted_by', $billing->name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'marketplace.entitlement_granted', 'user_id' => $billing->id]);
        $log = \App\Models\AuditLog::where('action', 'marketplace.entitlement_granted')->first();
        $this->assertSame('Sandbox plan for pilot vendor.', $log->metadata['reason']);
        $this->assertSame(5, $log->metadata['listing_limit']);
    }

    public function test_only_billing_and_super_admin_can_grant_and_moderators_support_and_vendors_cannot(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o, 'verified', 'none');
        $url = "/api/v1/admin/marketplace/vendors/{$v->id}/entitlements";
        $body = ['reason' => 'Trying to grant myself access.', 'days' => 30];

        foreach (['moderator', 'support', 'user', 'tenant'] as $role) {
            $this->actingAs($this->staff($role))->postJson($url, $body)->assertForbidden();
        }
        $this->actingAs($o)->postJson($url, $body)->assertForbidden(); // a vendor cannot grant itself a plan
        $this->assertSame(0, $v->entitlements()->count());

        $this->actingAs($this->staff('super_admin'))->postJson($url, $body)->assertCreated();
    }

    public function test_billing_history_is_visible_to_billing_but_not_moderators(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);

        $this->actingAs($this->staff('billing'))->getJson("/api/v1/admin/marketplace/vendors/{$v->id}/entitlements")->assertOk()->assertJsonCount(1, 'data.history');
        $this->actingAs($this->staff('moderator'))->getJson("/api/v1/admin/marketplace/vendors/{$v->id}/entitlements")->assertForbidden();
        $this->actingAs($this->staff('support'))->getJson("/api/v1/admin/marketplace/vendors/{$v->id}/entitlements")->assertForbidden();
    }

    public function test_grant_validation(): void
    {
        $v = $this->vendor($this->makeUser(['user']), 'verified', 'none');
        $url = "/api/v1/admin/marketplace/vendors/{$v->id}/entitlements";
        $billing = $this->staff('billing');

        $this->actingAs($billing)->postJson($url, ['reason' => 'ok reason', 'days' => 0])->assertStatus(422);
        $this->actingAs($billing)->postJson($url, ['reason' => 'ok reason', 'days' => 400])->assertStatus(422);
        $this->actingAs($billing)->postJson($url, ['reason' => 'no', 'days' => 30])->assertStatus(422);
        $this->actingAs($billing)->postJson($url, ['reason' => 'ok reason', 'starts_at' => now()->addDays(5)->toIso8601String(), 'ends_at' => now()->toIso8601String()])->assertStatus(422);
        // an end date on its own that is already in the past would make an inverted window
        $this->actingAs($billing)->postJson($url, ['reason' => 'ok reason', 'ends_at' => now()->subDays(3)->toIso8601String()])->assertStatus(422)->assertJsonPath('error.fields.ends_at.0', 'The end must be after the start of the access window.');
        $this->assertSame(0, $v->entitlements()->count());
    }

    // ---- banners -----------------------------------------------------------

    private function bannerPayload(array $over = []): array
    {
        return $over + [
            'title' => 'Diwali sale', 'alt_text' => 'Diwali sale at our shop', 'target_url' => 'https://shop.example.com/diwali',
            'starts_at' => now()->addDay()->toIso8601String(), 'ends_at' => now()->addDays(15)->toIso8601String(),
            'image' => UploadedFile::fake()->image('b.jpg', 970, 90),
        ];
    }

    public function test_banner_upload_happy_path_stores_a_private_draft(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);

        $res = $this->actingAs($o)->post("/api/v1/vendor/businesses/{$v->id}/banners", $this->bannerPayload(), ['Accept' => 'application/json'])->assertCreated();

        $res->assertJsonPath('data.status', 'draft');
        $banner = CatalogBanner::first();
        Storage::disk('local')->assertExists($banner->image_path);
        $this->assertStringNotContainsString($banner->image_path, $res->getContent()); // storage path is never exposed
        $this->assertNull($this->getJson('/api/v1/marketplace/banners')->json('data.0')); // draft is not public
    }

    public function test_banner_validation_rejects_unsafe_links_media_and_schedules(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $post = fn (array $over) => $this->actingAs($o)->post("/api/v1/vendor/businesses/{$v->id}/banners", $this->bannerPayload($over), ['Accept' => 'application/json']);

        // links
        foreach (['http://shop.example.com', 'javascript:alert(1)', 'https://user:pw@shop.example.com', 'https://192.168.1.5/x', 'https://localhost/x', 'https://127.0.0.1', 'ftp://x.example.com/f',
            'https://wa.me/919811122233', 'https://api.whatsapp.com/send?phone=1', 'https://t.me/shop', 'mailto:a@b.com', 'tel:+919811122233', 'not a url'] as $url) {
            $post(['target_url' => $url])->assertStatus(422, "$url should be rejected");
        }
        // alt text
        $post(['alt_text' => ''])->assertStatus(422);
        $post(['alt_text' => 'img'])->assertStatus(422);
        // media
        $post(['image' => UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf')])->assertStatus(422);
        $post(['image' => UploadedFile::fake()->create('x.svg', 10, 'image/svg+xml')])->assertStatus(422);
        $post(['image' => UploadedFile::fake()->image('big.jpg', 970, 90)->size(4096)])->assertStatus(422);          // too heavy
        $post(['image' => UploadedFile::fake()->image('square.jpg', 800, 800)])->assertStatus(422);                    // wrong shape
        $post(['image' => UploadedFile::fake()->image('tiny.jpg', 200, 20)])->assertStatus(422);                       // too small
        // schedule
        $post(['ends_at' => now()->addHours(1)->toIso8601String(), 'starts_at' => now()->addDays(2)->toIso8601String()])->assertStatus(422);
        $post(['starts_at' => now()->subDays(20)->toIso8601String(), 'ends_at' => now()->subDays(10)->toIso8601String()])->assertStatus(422);
        $post(['starts_at' => now()->toIso8601String(), 'ends_at' => now()->addDays(200)->toIso8601String()])->assertStatus(422);
        $post(['placement' => 'sidebar'])->assertStatus(422);

        $this->assertSame(0, CatalogBanner::count());
    }

    public function test_banner_quota_one_active_and_approval_flow_to_public_rendering(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $mod = $this->staff('moderator');
        $b1 = $this->banner($v, 'draft');
        $b2 = $this->banner($v, 'draft', ['title' => 'Second']);

        $this->actingAs($o)->postJson("/api/v1/vendor/businesses/{$v->id}/banners/{$b1->id}/submit")->assertOk();
        // the first is pending, which already holds the single slot at submission
        $this->actingAs($o)->postJson("/api/v1/vendor/businesses/{$v->id}/banners/{$b2->id}/submit")->assertStatus(409)->assertJsonPath('error.code', 'quota_exceeded');

        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/banners/{$b1->id}/approve")->assertOk();

        $public = $this->getJson('/api/v1/marketplace/banners')->assertOk()->json('data');
        $this->assertCount(1, $public);
        $this->assertTrue($public[0]['sponsored']);
        $this->assertSame('https://shop.example.com/offer', $public[0]['target_url']);
        $this->assertSame("/marketplace/banners/{$b1->id}/image", $public[0]['image_url']);
        $this->get("/api/v1/marketplace/banners/{$b1->id}/image")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_unapproved_scheduled_expired_stopped_and_unpaid_banners_are_not_public_and_their_images_404(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o, 'verified', 'active', ['banner_limit' => 10]);
        $cases = [
            'draft' => $this->banner($v, 'draft'),
            'pending' => $this->banner($v, 'pending'),
            'rejected' => $this->banner($v, 'rejected'),
            'stopped' => $this->banner($v, 'stopped'),
            'scheduled (future)' => $this->banner($v, 'approved', ['starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(9)]),
            'expired (past)' => $this->banner($v, 'approved', ['starts_at' => now()->subDays(9), 'ends_at' => now()->subDay()]),
        ];

        $this->assertSame([], $this->getJson('/api/v1/marketplace/banners')->json('data'));
        foreach ($cases as $label => $b) {
            $this->get("/api/v1/marketplace/banners/{$b->id}/image")->assertNotFound($label);
        }

        // a running approved banner whose vendor's plan lapses disappears too
        $live = $this->banner($v, 'approved');
        $this->assertCount(1, $this->getJson('/api/v1/marketplace/banners')->json('data'));
        VendorEntitlement::where('vendor_id', $v->id)->update(['ends_at' => now()->subSecond()]);
        $this->assertSame([], $this->getJson('/api/v1/marketplace/banners')->json('data'));
        $this->get("/api/v1/marketplace/banners/{$live->id}/image")->assertNotFound();
    }

    public function test_overlapping_approved_banners_in_one_placement_conflict(): void
    {
        $mod = $this->staff('moderator');
        $va = $this->vendor($this->makeUser(['user']));
        $vb = $this->vendor($this->makeUser(['user']));
        $a = $this->banner($va, 'approved', ['starts_at' => now()->addDay(), 'ends_at' => now()->addDays(10)]);
        $b = $this->banner($vb, 'pending', ['starts_at' => now()->addDays(5), 'ends_at' => now()->addDays(15)]);

        $queue = $this->actingAs($mod)->getJson('/api/v1/admin/marketplace/banners/queue')->json('data');
        $this->assertSame([$a->id], $queue[0]['slot_conflicts']);

        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/banners/{$b->id}/approve")
            ->assertStatus(409)->assertJsonPath('error.code', 'banner_slot_conflict')->assertJsonPath('conflicts.0', $a->id);
        $this->assertSame('pending', $b->fresh()->status);

        // resolve by stopping the other campaign
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/banners/{$a->id}/stop", ['reason' => 'Making room for another advertiser.'])->assertOk();
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/banners/{$b->id}/approve")->assertOk();
    }

    public function test_banner_review_permissions_reasons_and_vendor_withdrawal(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $b = $this->banner($v, 'pending');

        foreach (['billing', 'support', 'user'] as $role) {
            $this->actingAs($this->staff($role))->postJson("/api/v1/admin/marketplace/banners/{$b->id}/approve")->assertForbidden();
            $this->actingAs($this->staff($role))->getJson('/api/v1/admin/marketplace/banners/queue')->assertForbidden();
            $this->actingAs($this->staff($role))->get("/api/v1/admin/marketplace/banners/{$b->id}/image")->assertForbidden();
        }
        $mod = $this->staff('moderator');
        $this->actingAs($mod)->get("/api/v1/admin/marketplace/banners/{$b->id}/image")->assertOk();
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/banners/{$b->id}/reject", [])->assertStatus(422);
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/banners/{$b->id}/reject", ['reason' => 'The link points to a chat service.'])->assertOk();
        $this->actingAs($o)->getJson("/api/v1/vendor/businesses/{$v->id}/banners/{$b->id}")->assertJsonPath('data.review_reason', 'The link points to a chat service.');

        $live = $this->banner($v, 'approved');
        $this->actingAs($o)->postJson("/api/v1/vendor/businesses/{$v->id}/banners/{$live->id}/withdraw")->assertOk()->assertJsonPath('data.status', 'stopped');
        $this->assertSame([], $this->getJson('/api/v1/marketplace/banners')->json('data'));
    }

    public function test_banner_creative_preview_is_owner_only_and_never_cached(): void
    {
        $a = $this->makeUser(['user']);
        $b = $this->makeUser(['user']);
        $va = $this->vendor($a);
        $ban = $this->banner($va, 'draft');

        $res = $this->actingAs($a)->get("/api/v1/vendor/businesses/{$va->id}/banners/{$ban->id}/image")->assertOk();
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $this->actingAs($b)->get("/api/v1/vendor/businesses/{$va->id}/banners/{$ban->id}/image")->assertNotFound();
    }

    public function test_a_live_banner_is_never_changed_in_place_or_deleted_by_the_vendor(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $live = $this->banner($v, 'approved');

        // Since slice 8 an edit is staged as a revision (see MarketplaceBannerEditTest); the live banner itself does not change.
        $this->actingAs($o)->post("/api/v1/vendor/businesses/{$v->id}/banners/{$live->id}", ['title' => 'Changed after approval'], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.revision_pending', true);
        $this->actingAs($o)->deleteJson("/api/v1/vendor/businesses/{$v->id}/banners/{$live->id}")->assertStatus(409);
        $this->assertSame('Sale', $live->fresh()->title);

        // A banner that has ended or is waiting for first review is still locked.
        $stopped = $this->banner($v, 'stopped');
        $this->actingAs($o)->post("/api/v1/vendor/businesses/{$v->id}/banners/{$stopped->id}", ['title' => 'Nope here'], ['Accept' => 'application/json'])->assertStatus(409);
    }

    // ---- misc --------------------------------------------------------------

    public function test_slice_one_demo_listings_without_a_vendor_remain_visible(): void
    {
        $owner = $this->makeUser(['user']);
        $this->vendor($owner, 'draft', 'none'); // a vendor that exists must not affect vendor-less listings
        CatalogListing::create([
            'category_id' => CatalogCategory::where('slug', 'pg-rentals')->value('id'), 'city_id' => $this->domlur->city_id,
            'locality_id' => $this->domlur->id, 'title' => 'Demo listing', 'slug' => 'demo-listing', 'status' => 'published', 'published_at' => now()->subDay(),
        ]);

        $this->assertSame(1, $this->publicCount('pg-rentals'));
    }

    public function test_vendor_content_of_an_unverified_or_unpaid_vendor_is_never_public(): void
    {
        $o = $this->makeUser(['user']);
        foreach ([['submitted', 'active'], ['rejected', 'active'], ['draft', 'active'], ['verified', 'none'], ['verified', 'expired']] as [$status, $plan]) {
            $v = $this->vendor($o, $status, $plan);
            $this->listing($v, 'published');
        }

        $this->assertSame(0, $this->publicCount('pg-rentals'));
        $this->assertSame(0, $this->getJson('/api/v1/marketplace/listings')->json('meta.total'));
    }

    public function test_category_fields_endpoint_returns_all_active_fields_for_the_listing_form(): void
    {
        $o = $this->makeUser(['user']);

        $fields = $this->actingAs($o)->getJson('/api/v1/vendor/categories/pg-rentals/fields')->assertOk()->json('data.fields');
        $this->assertContains('meals_included', collect($fields)->pluck('key')->all());
        $this->actingAs($o)->getJson('/api/v1/vendor/categories/nope/fields')->assertNotFound();
    }

    public function test_listing_attributes_are_validated_against_the_category_fields(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);

        $this->actingAs($o)->postJson("/api/v1/vendor/businesses/{$v->id}/listings", ['category' => 'pg-rentals', 'title' => 'Bad attrs', 'attributes' => ['sharing' => 'Nope']])->assertStatus(422);
        $this->actingAs($o)->postJson("/api/v1/vendor/businesses/{$v->id}/listings", ['category' => 'pg-rentals', 'title' => 'Bad attrs', 'attributes' => ['made_up' => 1]])->assertStatus(422);
        $this->assertSame(0, $v->listings()->count());
    }

    public function test_audit_log_records_the_moderation_and_billing_trail(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o, 'submitted', 'none');
        $mod = $this->staff('moderator');
        $billing = $this->staff('billing');

        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/verify")->assertOk();
        $this->actingAs($billing)->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/entitlements", ['reason' => 'Pilot sandbox plan.', 'days' => 30])->assertCreated();
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/suspend", ['reason' => 'Policy breach confirmed.'])->assertOk();

        $actions = \App\Models\AuditLog::orderBy('id')->pluck('action')->all();
        $this->assertSame(['marketplace.vendor_verified', 'marketplace.entitlement_granted', 'marketplace.vendor_suspended'], $actions);
        // the trail never stores a contact value
        $this->assertStringNotContainsString('9811122233', json_encode(\App\Models\AuditLog::all()->toArray()));
    }

    public function test_the_demo_seeder_refuses_to_run_in_production_and_is_not_part_of_the_default_seed(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $users = User::count();

        // Called directly: the `db:seed` command itself asks for confirmation in production, which would
        // mask the seeder's own guard. The guard under test is inside the seeder.
        (new \Database\Seeders\MarketplaceDemoSeeder())->run();

        // nothing created: no demo staff, no vendors, no banners, no entitlements
        $this->assertSame($users, User::count());
        $this->assertSame(0, Vendor::count());
        $this->assertSame(0, CatalogBanner::count());
        $this->assertSame(0, VendorEntitlement::count());
        $this->assertFalse(User::where('email', 'like', '%@domlur.test')->exists());

        // and the standard seed path never calls it
        $default = file_get_contents(base_path('database/seeders/DatabaseSeeder.php'));
        $this->assertStringNotContainsString('MarketplaceDemoSeeder', $default);
    }

    public function test_the_marketplace_flag_defaults_to_off(): void
    {
        $config = file_get_contents(config_path('marketplace.php'));
        $this->assertMatchesRegularExpression("/'enabled'\\s*=>\\s*\\(bool\\)\\s*env\\('MARKETPLACE_ENABLED',\\s*false\\)/", $config);
        $this->assertMatchesRegularExpression('/^MARKETPLACE_ENABLED=false$/m', file_get_contents(base_path('.env.example')));
    }

    // ---- review follow-ups: staged profile changes -------------------------

    public function test_a_verified_vendors_name_change_is_staged_and_the_public_keeps_the_approved_name(): void
    {
        $owner = $this->makeUser(['user']);
        $mod = $this->staff('moderator');
        $v = $this->vendor($owner);
        $v->update(['name' => 'Honest Stays']);
        $this->banner($v, 'approved');

        $this->actingAs($owner)->putJson("/api/v1/vendor/businesses/{$v->id}", ['name' => 'CALL 98111 22233 NOW', 'description' => 'wa.me/919811122233'])
            ->assertOk()->assertJsonPath('data.vendor.name', 'Honest Stays')->assertJsonPath('data.vendor.pending_profile.name', 'CALL 98111 22233 NOW');

        $this->assertSame(['Honest Stays'], collect($this->getJson('/api/v1/marketplace/banners')->json('data'))->pluck('advertiser')->all());

        $show = $this->actingAs($mod)->getJson("/api/v1/admin/marketplace/vendors/{$v->id}")->assertOk();
        $this->assertContains('phone_number', $show->json('data.profile_flags'));
        $this->assertContains('messaging_link', $show->json('data.profile_flags'));

        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/profile/approve")->assertOk()->assertJsonPath('data.name', 'CALL 98111 22233 NOW');
        $this->assertNull($v->fresh()->pending_profile);
        $this->assertDatabaseHas('audit_logs', ['action' => 'marketplace.vendor_profile_approved']);
    }

    public function test_a_rejected_profile_change_is_discarded_with_a_reason_and_support_cannot_review_it(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $this->actingAs($owner)->putJson("/api/v1/vendor/businesses/{$v->id}", ['name' => 'New Name Co'])->assertOk();

        $this->actingAs($this->staff('support'))->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/profile/approve")->assertForbidden();
        $mod = $this->staff('moderator');
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/profile/reject", [])->assertStatus(422);
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/profile/reject", ['reason' => 'Name looks misleading'])->assertOk();

        $this->assertNull($v->fresh()->pending_profile);
        $this->assertNotSame('New Name Co', $v->fresh()->name);
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/profile/approve")->assertStatus(409);
    }

    public function test_an_unverified_vendor_edits_its_profile_directly(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner, 'draft', 'none');
        $this->actingAs($owner)->putJson("/api/v1/vendor/businesses/{$v->id}", ['name' => 'Renamed Draft'])->assertOk()->assertJsonPath('data.vendor.name', 'Renamed Draft');
        $this->assertNull($v->fresh()->pending_profile);
    }

    // ---- review follow-ups: separation of duties ---------------------------

    public function test_staff_cannot_verify_or_reject_a_business_they_belong_to_but_independent_staff_can(): void
    {
        foreach (['moderator', 'super_admin'] as $role) {
            $self = $this->staff($role);
            $v = $this->vendor($self, 'submitted', 'none');

            $this->actingAs($self)->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/verify")->assertForbidden()->assertJsonPath('error.code', 'conflict_of_interest');
            $this->actingAs($self)->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/reject", ['reason' => 'Not good enough'])->assertForbidden();
            $this->assertSame('submitted', $v->fresh()->status);

            $this->actingAs($this->staff('moderator'))->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/verify")->assertOk();
            $this->assertSame('verified', $v->fresh()->status);
        }
    }

    public function test_staff_cannot_reinstate_or_approve_a_profile_change_for_their_own_business(): void
    {
        $mod = $this->staff('moderator');
        $v = $this->vendor($mod, 'suspended');
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/reinstate")->assertForbidden();
        $this->assertSame('suspended', $v->fresh()->status);
        $this->actingAs($this->staff('moderator'))->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/reinstate")->assertOk();

        $v->update(['pending_profile' => ['name' => 'Self Approved'], 'pending_profile_at' => now()]);
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/profile/approve")->assertForbidden();
        $this->assertNotSame('Self Approved', $v->fresh()->name);
    }

    public function test_staff_cannot_approve_or_reject_content_of_their_own_business_but_independent_staff_can(): void
    {
        $mod = $this->staff('moderator');
        $other = $this->staff('moderator');
        $v = $this->vendor($mod);
        $listing = $this->listing($v, 'pending');
        $live = $this->listing($v, 'published');
        $rev = $live->revisions()->create(['data' => ['title' => 'Edited title'], 'status' => 'pending', 'submitted_at' => now()]);
        $banner = $this->banner($v, 'pending');

        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/listings/{$listing->id}/approve")->assertForbidden()->assertJsonPath('error.code', 'conflict_of_interest');
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/listings/{$listing->id}/reject", ['reason' => 'Because I said so'])->assertForbidden();
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/listing-revisions/{$rev->id}/approve")->assertForbidden();
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/listing-revisions/{$rev->id}/reject", ['reason' => 'Because I said so'])->assertForbidden();
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/banners/{$banner->id}/approve")->assertForbidden();
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/banners/{$banner->id}/reject", ['reason' => 'Because I said so'])->assertForbidden();
        $this->assertSame(['pending', 'published', 'pending'], [$listing->fresh()->status, $live->fresh()->status, $banner->fresh()->status]);
        $this->assertSame('pending', $rev->fresh()->status);

        $this->actingAs($other)->postJson("/api/v1/admin/marketplace/listings/{$listing->id}/approve")->assertOk();
        $this->actingAs($other)->postJson("/api/v1/admin/marketplace/listing-revisions/{$rev->id}/approve")->assertOk();
        $this->actingAs($other)->postJson("/api/v1/admin/marketplace/banners/{$banner->id}/approve")->assertOk();
        $this->assertSame('Edited title', $live->fresh()->title);
        $this->assertSame('approved', $banner->fresh()->status);
    }

    public function test_billing_staff_cannot_grant_access_to_their_own_business_but_independent_billing_can(): void
    {
        $billing = $this->staff('billing');
        $v = $this->vendor($billing, 'verified', 'none');

        $this->actingAs($billing)->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/entitlements", ['reason' => 'Granting myself access'])->assertForbidden()->assertJsonPath('error.code', 'conflict_of_interest');
        $this->assertSame(0, $v->entitlements()->count());

        $this->actingAs($this->staff('billing'))->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/entitlements", ['reason' => 'Paid by bank transfer'])->assertCreated();
        $this->assertSame(1, $v->entitlements()->count());
    }

    public function test_staff_may_still_stop_or_suspend_their_own_business_since_that_only_removes_content(): void
    {
        $mod = $this->staff('moderator');
        $v = $this->vendor($mod);
        $live = $this->listing($v, 'published');
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/listings/{$live->id}/stop", ['reason' => 'Taking it down'])->assertOk();
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/suspend", ['reason' => 'Self suspension'])->assertOk();
    }

    // ---- review follow-ups: stale state and locks --------------------------

    public function test_review_actions_on_content_the_vendor_already_changed_are_refused(): void
    {
        $owner = $this->makeUser(['user']);
        $mod = $this->staff('moderator');
        $v = $this->vendor($owner);
        $listing = $this->listing($v, 'archived');
        $banner = $this->banner($v, 'stopped');

        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/listings/{$listing->id}/approve")->assertStatus(409);
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/listings/{$listing->id}/reject", ['reason' => 'Too late to reject'])->assertStatus(409);
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/banners/{$banner->id}/approve")->assertStatus(409);
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/banners/{$banner->id}/reject", ['reason' => 'Too late to reject'])->assertStatus(409);
        $this->assertSame(['archived', 'stopped'], [$listing->fresh()->status, $banner->fresh()->status]);
    }

    public function test_banner_approval_is_serialised_per_placement_and_releases_its_lock(): void
    {
        $mod = $this->staff('moderator');
        $a = $this->vendor($this->makeUser(['user']));
        $banner = $this->banner($a, 'pending');

        config(['marketplace.banners.approval_lock_wait' => 0]);
        $held = \Illuminate\Support\Facades\Cache::lock('marketplace:banner-placement:home_top', 30);
        $this->assertTrue($held->get());
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/banners/{$banner->id}/approve")->assertStatus(503)->assertJsonPath('error.code', 'busy');
        $this->assertSame('pending', $banner->fresh()->status);
        $held->release();

        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/banners/{$banner->id}/approve")->assertOk();
        $free = \Illuminate\Support\Facades\Cache::lock('marketplace:banner-placement:home_top', 5);
        $this->assertTrue($free->get(), 'the placement lock must be released after an approval');
        $free->release();
    }

    // ---- review follow-ups: grants, suspension, links, localities ----------

    public function test_an_overlapping_manual_grant_is_rejected_until_a_replacement_policy_exists(): void
    {
        $billing = $this->staff('billing');
        $v = $this->vendor($this->makeUser(['user'])); // active now, ends in ~29 days, 5 listings
        $url = "/api/v1/admin/marketplace/vendors/{$v->id}/entitlements";

        $this->actingAs($billing)->postJson($url, [
            'reason' => 'Short promo window', 'starts_at' => now()->toIso8601String(), 'ends_at' => now()->addDays(3)->toIso8601String(), 'listing_limit' => 50,
        ])->assertStatus(422)->assertJsonPath('error.fields.starts_at.0', fn ($m) => str_contains($m, 'overlaps'));
        $this->assertSame(1, $v->entitlements()->count());
        $this->assertSame(5, $this->actingAs($billing)->getJson($url)->json('data.plan.limits.listings'));

        // Chaining after the current window (no start given) and an explicit adjacent window both remain fine.
        $this->actingAs($billing)->postJson($url, ['reason' => 'Renewal paid', 'days' => 30])->assertCreated();
        $end = $v->entitlements()->orderByDesc('ends_at')->first()->ends_at;
        $this->actingAs($billing)->postJson($url, ['reason' => 'Adjacent window', 'starts_at' => $end->toIso8601String(), 'days' => 10])->assertCreated();
        $this->assertSame(3, $v->entitlements()->count());
    }

    public function test_a_suspended_business_cannot_withdraw_or_delete_banners(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner, 'suspended');
        $live = $this->banner($v, 'approved');
        $draft = $this->banner($v, 'draft');

        $this->actingAs($owner)->postJson("/api/v1/vendor/businesses/{$v->id}/banners/{$live->id}/withdraw")->assertForbidden()->assertJsonPath('error.code', 'vendor_suspended');
        $this->actingAs($owner)->deleteJson("/api/v1/vendor/businesses/{$v->id}/banners/{$draft->id}")->assertForbidden()->assertJsonPath('error.code', 'vendor_suspended');
        $this->assertSame('approved', $live->fresh()->status);
        $this->assertNotNull($draft->fresh());
    }

    public function test_banner_links_must_be_real_public_hostnames(): void
    {
        $rule = new \App\Rules\SafeBannerUrl;
        $passes = fn (string $u) => ! \Illuminate\Support\Facades\Validator::make(['u' => $u], ['u' => [$rule]])->fails();

        foreach (['https://127.1/', 'https://0x7f.1/', 'https://10.1/', 'https://2130706433/', 'https://017700000001/', 'https://[::1]/', 'https://intranet/', 'https://printer.local/', 'https://shop.example.123/', 'http://shop.example.com/', 'https://wa.me/919811122233', 'https://user:pw@shop.example.com/'] as $bad) {
            $this->assertFalse($passes($bad), "$bad should be rejected");
        }
        foreach (['https://shop.example.com/offer?x=1', 'https://www.example.co.in/', 'https://xn--bcher-kva.example/'] as $good) {
            $this->assertTrue($passes($good), "$good should be accepted");
        }
    }

    public function test_a_listing_locality_must_belong_to_the_businesses_city(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $other = \App\Models\City::create(['name' => 'Chennai', 'slug' => 'chennai', 'is_active' => true]);
        $far = Locality::create(['city_id' => $other->id, 'slug' => 'tnagar', 'name' => 'T Nagar']);
        $near = Locality::create(['city_id' => $this->domlur->city_id, 'slug' => 'indiranagar', 'name' => 'Indiranagar']);

        $base = "/api/v1/vendor/businesses/{$v->id}/listings";
        $this->actingAs($owner)->postJson($base, ['category' => 'pg-rentals', 'title' => 'Far away PG', 'locality_id' => $far->id])->assertStatus(422);
        $this->actingAs($owner)->postJson($base, ['category' => 'pg-rentals', 'title' => 'Nearby PG', 'locality_id' => $near->id])->assertCreated();

        $draft = $this->listing($v, 'draft');
        $this->actingAs($owner)->putJson("$base/{$draft->id}", ['locality_id' => $far->id])->assertStatus(422);
        $this->actingAs($owner)->putJson("$base/{$draft->id}", ['locality_id' => $near->id])->assertOk();
    }
}
