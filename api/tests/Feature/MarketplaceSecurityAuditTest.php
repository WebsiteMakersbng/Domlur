<?php

namespace Tests\Feature;

use App\Models\CatalogCategory;
use App\Models\CatalogListing;
use App\Models\City;
use App\Models\CustomerEntitlement;
use App\Models\Locality;
use App\Models\MarketplaceOrder;
use App\Models\MarketplacePlan;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorEntitlement;
use Database\Seeders\MarketplaceCategorySeeder;
use Illuminate\Support\Facades\Storage;

/**
 * Marketplace security audit (2026-11-25, chunk 12): mass assignment, cross-business access to the plan and billing
 * screens, staff-only APIs, rate limits on payment and reveal, and sensitive fields in responses.
 */
class MarketplaceSecurityAuditTest extends ApiTestCase
{
    private Locality $domlur;

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.enabled' => true, 'marketplace.billing.webhook_secret' => 'test-secret', 'marketplace.billing.simulator' => false, 'marketplace.billing.live_checkout' => false]);
        Storage::fake('local');
        $this->seed(MarketplaceCategorySeeder::class);
        $city = City::firstOrCreate(['slug' => 'bengaluru'], ['name' => 'Bengaluru', 'is_active' => true]);
        $this->domlur = Locality::firstOrCreate(['city_id' => $city->id, 'slug' => 'domlur'], ['name' => 'Domlur']);
    }

    private function vendor(User $owner, string $status = 'verified'): Vendor
    {
        $v = Vendor::create([
            'name' => 'Biz '.uniqid(), 'slug' => 'biz-'.uniqid(), 'category_id' => CatalogCategory::where('slug', 'pg-rentals')->value('id'),
            'city_id' => $this->domlur->city_id, 'locality_id' => $this->domlur->id, 'description' => 'A business', 'status' => $status,
            'submitted_at' => now()->subHours(5),
        ]);
        $v->members()->attach($owner->id, ['role' => 'owner']);
        $v->contact()->create(['phone' => '9811122233', 'email' => 'owner@biz.example', 'consent_at' => now()]);
        VendorEntitlement::create(['vendor_id' => $v->id, 'status' => 'active', 'source' => 'test', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(29), 'listing_limit' => 5, 'banner_limit' => 1]);

        return $v;
    }

    private function publishedListing(Vendor $v): CatalogListing
    {
        return CatalogListing::create([
            'vendor_id' => $v->id, 'category_id' => $v->category_id, 'city_id' => $v->city_id, 'locality_id' => $v->locality_id,
            'title' => 'Live listing', 'slug' => 'live-'.uniqid(), 'summary' => 'S', 'attributes' => ['sharing' => 'Single'],
            'status' => 'published', 'published_at' => now()->subDay(),
        ]);
    }

    // ---- mass assignment ---------------------------------------------------

    public function test_a_new_business_cannot_set_its_own_status_or_owner(): void
    {
        $u = $this->makeUser(['user']);
        $other = $this->makeUser(['user']);
        $id = $this->actingAs($u)->postJson('/api/v1/vendor/businesses', [
            'name' => 'Sneaky Biz', 'category' => 'pg-rentals', 'locality_id' => $this->domlur->id, 'phone' => '9811122233', 'consent' => true,
            'status' => 'verified', 'reviewed_by' => $u->id, 'reviewed_at' => now()->toIso8601String(), 'slug' => 'chosen-slug', 'user_id' => $other->id,
        ])->assertCreated()->json('data.vendor.id');

        $v = Vendor::findOrFail($id);
        $this->assertSame('draft', $v->status);
        $this->assertNull($v->reviewed_by);
        $this->assertNotSame('chosen-slug', $v->slug);
        $this->assertSame([$u->id], $v->members()->pluck('users.id')->all());
    }

    public function test_a_business_update_ignores_status_and_review_fields(): void
    {
        $u = $this->makeUser(['user']);
        $v = $this->vendor($u, 'draft');
        $this->actingAs($u)->putJson("/api/v1/vendor/businesses/{$v->id}", [
            'description' => 'Updated', 'status' => 'verified', 'status_reason' => null, 'suspended_at' => null, 'category_id' => 999,
        ])->assertOk();

        $v->refresh();
        $this->assertSame('draft', $v->status);
        $this->assertSame('Updated', $v->description);
        $this->assertSame(CatalogCategory::where('slug', 'pg-rentals')->value('id'), $v->category_id);
    }

    public function test_a_listing_cannot_be_created_or_edited_into_a_published_featured_or_foreign_listing(): void
    {
        $a = $this->makeUser(['user']);
        $va = $this->vendor($a);
        $vb = $this->vendor($this->makeUser(['user']));

        $id = $this->actingAs($a)->postJson("/api/v1/vendor/businesses/{$va->id}/listings", [
            'category' => 'pg-rentals', 'title' => 'My PG room', 'attributes' => ['sharing' => 'Single'],
            'status' => 'published', 'published_at' => now()->subDay()->toIso8601String(), 'vendor_id' => $vb->id, 'is_featured' => true,
            'reviewed_by' => $a->id, 'expires_at' => null,
        ])->assertCreated()->json('data.id');

        $l = CatalogListing::findOrFail($id);
        $this->assertSame('draft', $l->status);
        $this->assertNull($l->published_at);
        $this->assertSame($va->id, $l->vendor_id);
        $this->assertNull($l->reviewed_by);

        $this->actingAs($a)->putJson("/api/v1/vendor/businesses/{$va->id}/listings/{$id}", [
            'title' => 'My PG room, edited', 'status' => 'published', 'vendor_id' => $vb->id, 'published_at' => now()->toIso8601String(),
        ])->assertOk();
        $l->refresh();
        $this->assertSame('draft', $l->status);
        $this->assertSame($va->id, $l->vendor_id);
        $this->assertNull($l->published_at);
        // Not visible publicly.
        $this->getJson("/api/v1/marketplace/listings/{$l->slug}")->assertNotFound();
    }

    // ---- another business's plan and billing screens ------------------------

    public function test_another_business_plan_billing_and_performance_screens_are_404(): void
    {
        $a = $this->makeUser(['user']);
        $va = $this->vendor($a);
        $b = $this->makeUser(['user']);
        $this->vendor($b);

        $this->actingAs($b);
        $this->getJson("/api/v1/vendor/businesses/{$va->id}/billing")->assertNotFound();
        $this->postJson("/api/v1/vendor/businesses/{$va->id}/billing/orders")->assertNotFound();
        $this->getJson("/api/v1/vendor/businesses/{$va->id}/plan-transition")->assertNotFound();
        $this->putJson("/api/v1/vendor/businesses/{$va->id}/plan-transition/selection", ['listing_ids' => [], 'banner_ids' => []])->assertNotFound();
        $this->deleteJson("/api/v1/vendor/businesses/{$va->id}/plan-transition/selection")->assertNotFound();
        $this->getJson("/api/v1/vendor/businesses/{$va->id}/performance")->assertNotFound();
        $this->assertSame(0, MarketplaceOrder::count());
    }

    public function test_a_customer_order_cannot_be_paid_or_read_through_a_business_url(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $uuid = $this->actingAs($owner)->postJson('/api/v1/marketplace/billing/customer/orders')->assertCreated()->json('data.id');

        // The customer order is not the business's order, even though the same person paid for both.
        $this->actingAs($owner)->getJson("/api/v1/vendor/businesses/{$v->id}/billing/orders/{$uuid}")->assertNotFound();
    }

    // ---- staff-only APIs ---------------------------------------------------

    public function test_customers_and_vendors_cannot_use_staff_marketplace_apis(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $l = $this->publishedListing($v);

        foreach ([$owner, $this->makeUser(['user']), $this->makeUser(['tenant'])] as $who) {
            $this->actingAs($who);
            $this->getJson('/api/v1/admin/marketplace/vendors')->assertForbidden();
            $this->getJson("/api/v1/admin/marketplace/vendors/{$v->id}")->assertForbidden();
            $this->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/verify")->assertForbidden();
            $this->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/suspend", ['reason' => 'x'])->assertForbidden();
            $this->getJson('/api/v1/admin/marketplace/listings/queue')->assertForbidden();
            $this->postJson("/api/v1/admin/marketplace/listings/{$l->id}/stop", ['reason' => 'x'])->assertForbidden();
            $this->getJson('/api/v1/admin/marketplace/billing/orders')->assertForbidden();
            $this->postJson("/api/v1/admin/marketplace/vendors/{$v->id}/entitlements", ['days' => 365, 'reason' => 'free'])->assertForbidden();
            $this->getJson('/api/v1/admin/marketplace/categories')->assertForbidden();
            $this->postJson('/api/v1/admin/marketplace/categories', ['name' => 'Hack', 'slug' => 'hack'])->assertForbidden();
        }
        $this->assertSame(1, VendorEntitlement::where('vendor_id', $v->id)->count());
        $this->assertSame('published', $l->fresh()->status);
    }

    // ---- rate limits -------------------------------------------------------

    public function test_contact_reveal_is_rate_limited_per_user(): void
    {
        $u = $this->makeUser(['user']);
        CustomerEntitlement::create(['user_id' => $u->id, 'plan_id' => MarketplacePlan::where('code', 'customer_30d')->value('id'), 'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(29), 'status' => 'active', 'source' => 'test', 'reveal_limit' => 10]);
        $l = $this->publishedListing($this->vendor($this->makeUser(['user'])));

        for ($i = 0; $i < 30; $i++) {
            $this->actingAs($u)->postJson("/api/v1/marketplace/listings/{$l->slug}/reveal-contact")->assertOk();
        }
        $this->actingAs($u)->postJson("/api/v1/marketplace/listings/{$l->slug}/reveal-contact")->assertStatus(429);
    }

    public function test_checkout_is_rate_limited_per_user(): void
    {
        $u = $this->makeUser(['user']);
        for ($i = 0; $i < 60; $i++) {
            $this->actingAs($u)->postJson('/api/v1/marketplace/billing/customer/orders')->assertSuccessful();
        }
        $this->actingAs($u)->postJson('/api/v1/marketplace/billing/customer/orders')->assertStatus(429);
        $this->assertSame(1, MarketplaceOrder::count()); // and the 60 accepted taps reused one open order
    }

    // ---- sensitive fields --------------------------------------------------

    public function test_portal_and_billing_responses_carry_no_secrets_or_other_peoples_emails(): void
    {
        $owner = $this->makeUser(['user'], ['email' => 'owner-person@example.test', 'password' => 'FictionalPassword123']);
        $member = $this->makeUser(['user'], ['email' => 'member-person@example.test', 'password' => 'FictionalPassword123']);
        $v = $this->vendor($owner);
        $v->members()->attach($member->id, ['role' => 'staff']);
        $this->actingAs($owner)->postJson("/api/v1/vendor/businesses/{$v->id}/billing/orders")->assertCreated();

        $bodies = [
            $this->actingAs($member)->getJson("/api/v1/vendor/businesses/{$v->id}")->assertOk()->getContent(),
            $this->actingAs($member)->getJson("/api/v1/vendor/businesses/{$v->id}/billing")->assertOk()->getContent(),
            $this->actingAs($member)->getJson('/api/v1/vendor/businesses')->assertOk()->getContent(),
            $this->actingAs($this->makeUser(['billing']))->getJson('/api/v1/admin/marketplace/billing/orders')->assertOk()->getContent(),
        ];
        foreach ($bodies as $body) {
            $this->assertStringNotContainsString('owner-person@example.test', $body);
            $this->assertStringNotContainsString('password', $body);
            $this->assertStringNotContainsString('remember_token', $body);
            $this->assertStringNotContainsString('idempotency_key', $body);
            $this->assertStringNotContainsString('test-secret', $body);
        }
    }
}
