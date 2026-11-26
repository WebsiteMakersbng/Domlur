<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CatalogCategory;
use App\Models\CatalogListing;
use App\Models\City;
use App\Models\Locality;
use App\Models\MarketplaceOrder;
use App\Models\MarketplacePlan;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorEntitlement;
use Database\Seeders\MarketplaceCategorySeeder;
use Illuminate\Support\Facades\Storage;

/** Chunks 5-7: admin vendor management, listing approval, plan catalogue, orders and entitlement actions. */
class MarketplaceAdminTest extends ApiTestCase
{
    private const A = '/api/v1/admin/marketplace';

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

    private function vendor(User $owner, string $status = 'verified', bool $plan = true, ?string $name = null): Vendor
    {
        $v = Vendor::create(['name' => $name ?? 'Biz '.uniqid(), 'slug' => 'biz-'.uniqid(), 'category_id' => CatalogCategory::where('slug', 'pg-rentals')->value('id'),
            'city_id' => $this->domlur->city_id, 'locality_id' => $this->domlur->id, 'description' => 'A business', 'status' => $status, 'submitted_at' => now()->subHours(5)]);
        $v->members()->attach($owner->id, ['role' => 'owner']);
        if ($plan) {
            VendorEntitlement::create(['vendor_id' => $v->id, 'status' => 'active', 'source' => 'manual', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(29), 'listing_limit' => 5, 'banner_limit' => 1]);
        }

        return $v;
    }

    private function listing(Vendor $v, string $status = 'pending', array $over = []): CatalogListing
    {
        static $n = 0;
        $n++;

        return CatalogListing::create($over + ['vendor_id' => $v->id, 'category_id' => $v->category_id, 'city_id' => $v->city_id, 'locality_id' => $v->locality_id,
            'title' => "Admin listing $n", 'slug' => "admin-listing-$n-".uniqid(), 'summary' => 'Summary', 'attributes' => ['sharing' => 'Single'], 'status' => $status,
            'submitted_at' => $status === 'pending' ? now()->subHours(3) : null, 'published_at' => $status === 'published' ? now()->subDay() : null]);
    }

    private function staff(string $role): User
    {
        return $this->makeUser([$role]);
    }

    private function audit(string $action): int
    {
        return AuditLog::where('action', $action)->count();
    }

    public function test_every_new_admin_endpoint_rejects_guests_and_unpermitted_staff(): void
    {
        $owner = $this->makeUser(['tenant']);
        $v = $this->vendor($owner);
        $l = $this->listing($v);
        $plan = MarketplacePlan::first();
        $calls = [
            ['put', "/vendors/{$v->id}", ['name' => 'X', 'reason' => 'Some reason']],
            ['delete', "/vendors/{$v->id}", ['reason' => 'Some reason']],
            ['get', '/listings', []],
            ['put', "/listings/{$l->id}", ['title' => 'Xyz', 'reason' => 'Some reason']],
            ['post', "/listings/{$l->id}/request-changes", ['reason' => 'Some reason']],
            ['post', "/listings/{$l->id}/publish", []],
            ['delete', "/listings/{$l->id}", ['reason' => 'Some reason']],
            ['get', '/plans', []],
            ['post', '/plans', []],
            ['put', "/plans/{$plan->id}", ['name' => 'Renamed plan']],
            ['delete', "/plans/{$plan->id}", []],
            ['post', "/vendors/{$v->id}/entitlements/1/revoke", ['reason' => 'Some reason']],
        ];
        foreach ($calls as [$m, $url, $body]) {
            $this->{$m.'Json'}(self::A.$url, $body)->assertUnauthorized();
        }
        // billing may revoke (its permission) but nothing else; support nothing; moderator may not touch plans or revoke.
        foreach ($calls as [$m, $url, $body]) {
            foreach (['support', 'billing', 'moderator', 'tenant'] as $role) {
                $allowed = ($role === 'billing' && str_contains($url, 'revoke'))
                    || ($role === 'moderator' && (str_contains($url, '/vendors/') || str_contains($url, '/listings')) && ! str_contains($url, 'revoke'));
                if (! $allowed) {
                    $this->actingAs($this->staff($role))->{$m.'Json'}(self::A.$url, $body)->assertForbidden();
                }
            }
        }
    }

    public function test_vendor_list_search_and_filters(): void
    {
        $o = $this->makeUser(['tenant']);
        $this->vendor($o, 'verified', true, 'Lakeview Stays');
        $this->vendor($o, 'submitted', false, 'Tiffin Hub');
        $mod = $this->staff('moderator');
        $this->actingAs($mod)->getJson(self::A.'/vendors?q=lake')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Lakeview Stays');
        $this->actingAs($mod)->getJson(self::A.'/vendors?q=%25')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($mod)->getJson(self::A.'/vendors?status=submitted')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($mod)->getJson(self::A.'/vendors?status=bogus')->assertStatus(422);
        $this->actingAs($mod)->getJson(self::A.'/vendors?category=pg-rentals')->assertOk()->assertJsonCount(2, 'data');
        $this->actingAs($mod)->getJson(self::A.'/vendors?category=nope')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_staff_can_edit_a_vendor_profile_with_a_reason_and_it_is_audited(): void
    {
        $v = $this->vendor($this->makeUser(['tenant']));
        $mod = $this->staff('moderator');
        $this->actingAs($mod)->putJson(self::A."/vendors/{$v->id}", ['name' => 'New Name'])->assertStatus(422);
        $this->actingAs($mod)->putJson(self::A."/vendors/{$v->id}", ['name' => 'New Name', 'reason' => 'Fix spelling of the name'])->assertOk()->assertJsonPath('data.name', 'New Name');
        $this->assertSame('New Name', $v->fresh()->name);
        $this->assertSame(1, $this->audit('marketplace.vendor_edited'));
        // A staff member who belongs to the business cannot edit it.
        $v->members()->attach($mod->id, ['role' => 'staff']);
        $this->actingAs($mod)->putJson(self::A."/vendors/{$v->id}", ['name' => 'Self Edit', 'reason' => 'Trying my own'])->assertForbidden();
    }

    public function test_safe_delete_only_removes_a_business_with_no_history(): void
    {
        $o = $this->makeUser(['tenant']);
        $mod = $this->staff('moderator');
        $body = ['reason' => 'Duplicate registration'];

        $live = $this->vendor($o, 'verified');
        $this->actingAs($mod)->deleteJson(self::A."/vendors/{$live->id}", $body)->assertStatus(409);
        $this->actingAs($mod)->deleteJson(self::A."/vendors/{$live->id}", [])->assertStatus(422);

        $withListing = $this->vendor($o, 'rejected', false);
        $this->listing($withListing, 'draft');
        $this->actingAs($mod)->deleteJson(self::A."/vendors/{$withListing->id}", $body)->assertStatus(409)->assertJsonPath('error.code', 'has_history')->assertJsonPath('blockers.listings', 1);

        $withOrder = $this->vendor($o, 'rejected', false);
        MarketplaceOrder::create(['plan_id' => MarketplacePlan::where('audience', 'vendor')->value('id'), 'audience' => 'vendor', 'user_id' => $o->id, 'vendor_id' => $withOrder->id,
            'amount_paise' => 100, 'currency' => 'INR', 'status' => 'created', 'provider' => 'sandbox']);
        $this->actingAs($mod)->deleteJson(self::A."/vendors/{$withOrder->id}", $body)->assertStatus(409);

        $clean = $this->vendor($o, 'rejected', false);
        $this->actingAs($mod)->deleteJson(self::A."/vendors/{$clean->id}", $body)->assertOk();
        $this->assertNull(Vendor::find($clean->id));
        $this->assertSame(1, $this->audit('marketplace.vendor_deleted'));
        $this->assertNotNull(Vendor::find($withListing->id));
    }

    public function test_suspend_and_reinstate_change_the_public_view_and_are_audited(): void
    {
        $v = $this->vendor($this->makeUser(['tenant']));
        $this->listing($v, 'published');
        $mod = $this->staff('moderator');
        $count = fn () => collect($this->getJson('/api/v1/marketplace/categories')->json('data'))->firstWhere('slug', 'pg-rentals')['listing_count'];
        $this->assertSame(1, $count());
        $this->actingAs($mod)->postJson(self::A."/vendors/{$v->id}/suspend", ['reason' => 'Complaints from customers'])->assertOk();
        $this->assertSame(0, $count());
        $this->actingAs($mod)->postJson(self::A."/vendors/{$v->id}/reinstate")->assertOk();
        $this->assertSame(1, $count());
        $this->assertSame(1, $this->audit('marketplace.vendor_suspended'));
        $this->assertSame(1, $this->audit('marketplace.vendor_reinstated'));
    }

    public function test_listing_index_searches_and_filters_by_status_vendor_and_category(): void
    {
        $o = $this->makeUser(['tenant']);
        $a = $this->vendor($o, 'verified', true, 'Alpha Rooms');
        $b = $this->vendor($o, 'verified', true, 'Bravo Rooms');
        $this->listing($a, 'pending', ['title' => 'Sunny single room']);
        $this->listing($b, 'published', ['title' => 'Shared flat']);
        $mod = $this->staff('moderator');
        $get = fn (string $qs) => $this->actingAs($mod)->getJson(self::A."/listings?$qs")->assertOk()->json('data');
        $this->assertCount(2, $get(''));
        $this->assertCount(1, $get('status=pending'));
        $this->assertCount(1, $get('q=sunny'));
        $this->assertCount(1, $get('q=bravo'));
        $this->assertCount(1, $get("vendor_id={$a->id}"));
        $this->assertCount(2, $get('category=pg-rentals'));
        $this->assertCount(0, $get('category=packers-movers'));
        $this->actingAs($mod)->getJson(self::A.'/listings?status=bogus')->assertStatus(422);
    }

    public function test_request_changes_reaches_the_vendor_and_edit_publish_unpublish_delete_flow(): void
    {
        $owner = $this->makeUser(['tenant']);
        $v = $this->vendor($owner);
        $l = $this->listing($v, 'pending');
        $mod = $this->staff('moderator');
        $u = self::A."/listings/{$l->id}";

        $this->actingAs($mod)->postJson("$u/request-changes", [])->assertStatus(422);
        $this->actingAs($mod)->postJson("$u/request-changes", ['reason' => 'Please add the sharing type.'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->assertSame(1, $this->audit('marketplace.listing_changes_requested'));
        // The reason is what the vendor sees on their own listing.
        $this->actingAs($owner)->getJson("/api/v1/vendor/businesses/{$v->id}/listings/{$l->id}")->assertOk()->assertJsonPath('data.review_reason', 'Please add the sharing type.');
        $this->actingAs($mod)->postJson("$u/request-changes", ['reason' => 'Again please.'])->assertStatus(409);

        // Staff edit, then publish directly.
        $this->actingAs($mod)->putJson($u, ['title' => 'Better title'])->assertStatus(422);
        $this->actingAs($mod)->putJson($u, ['title' => 'Better title', 'reason' => 'Clearer title'])->assertOk()->assertJsonPath('data.title', 'Better title');
        $this->assertSame(1, $this->audit('marketplace.listing_edited'));
        $this->actingAs($mod)->postJson("$u/publish")->assertOk()->assertJsonPath('data.status', 'published');
        $this->assertSame('published', $l->fresh()->status);
        $this->actingAs($mod)->postJson("$u/publish")->assertStatus(409);

        // Live: cannot delete, must unpublish first; unpublish is the stop action.
        $this->actingAs($mod)->deleteJson($u, ['reason' => 'Not needed anymore'])->assertStatus(409);
        $this->actingAs($mod)->postJson("$u/stop", ['reason' => 'Taking it down'])->assertOk()->assertJsonPath('data.status', 'archived');
        $this->actingAs($mod)->postJson("$u/publish")->assertOk(); // an unpublished listing can be republished
        $this->actingAs($mod)->postJson("$u/stop", ['reason' => 'Taking it down again'])->assertOk();
        $this->actingAs($mod)->deleteJson($u, ['reason' => 'Not needed anymore'])->assertOk();
        $this->assertNull(CatalogListing::find($l->id));
        $this->assertSame(1, $this->audit('marketplace.listing_deleted'));
    }

    public function test_publish_respects_the_vendor_quota(): void
    {
        $v = $this->vendor($this->makeUser(['tenant']));
        $v->entitlements()->update(['listing_limit' => 1]);
        $this->listing($v, 'published');
        $pending = $this->listing($v, 'pending');
        $this->actingAs($this->staff('moderator'))->postJson(self::A."/listings/{$pending->id}/publish")->assertStatus(409);
        $this->assertSame('pending', $pending->fresh()->status);
    }

    public function test_listing_show_has_vendor_and_public_url(): void
    {
        $v = $this->vendor($this->makeUser(['tenant']));
        $l = $this->listing($v, 'published');
        $r = $this->actingAs($this->staff('moderator'))->getJson(self::A."/listings/{$l->id}")->assertOk();
        $r->assertJsonPath('data.vendor.id', $v->id)->assertJsonPath('data.public_url', "/directory/pg-rentals/{$l->slug}");
    }

    public function test_plan_crud_is_super_admin_only_validated_and_audited_and_flows_to_the_public_plans(): void
    {
        $admin = $this->staff('super_admin');
        $this->actingAs($admin)->getJson(self::A.'/plans')->assertOk()->assertJsonCount(3, 'data');

        // Validation.
        $this->actingAs($admin)->postJson(self::A.'/plans', [])->assertStatus(422);
        $this->actingAs($admin)->postJson(self::A.'/plans', ['code' => 'Bad Code', 'audience' => 'vendor', 'name' => 'Pro', 'duration_days' => 30, 'price_paise' => 5000, 'listing_limit' => 3, 'banner_limit' => 1])->assertStatus(422);
        $this->actingAs($admin)->postJson(self::A.'/plans', ['code' => 'vendor_pro_90d', 'audience' => 'vendor', 'name' => 'Pro', 'duration_days' => 90, 'price_paise' => 50, 'listing_limit' => 3, 'banner_limit' => 1])->assertStatus(422);
        $this->actingAs($admin)->postJson(self::A.'/plans', ['code' => 'vendor_pro_90d', 'audience' => 'vendor', 'name' => 'Pro', 'duration_days' => 90, 'price_paise' => 250000, 'listing_limit' => 3, 'banner_limit' => 1, 'reveal_limit' => 5])->assertStatus(422);
        $this->actingAs($admin)->postJson(self::A.'/plans', ['code' => 'vendor_lite_30d', 'audience' => 'vendor', 'name' => 'Dup', 'duration_days' => 30, 'price_paise' => 5000, 'listing_limit' => 3, 'banner_limit' => 1])->assertStatus(422);

        // Create shows in the public vendor plans.
        $this->actingAs($admin)->postJson(self::A.'/plans', ['code' => 'vendor_pro_90d', 'audience' => 'vendor', 'name' => 'Vendor Pro (90 days)', 'duration_days' => 90, 'price_paise' => 250000, 'listing_limit' => 12, 'banner_limit' => 3])
            ->assertCreated()->assertJsonPath('data.price', '₹2,500.00');
        $public = fn () => collect($this->getJson('/api/v1/marketplace/billing/plans')->assertOk()->json('data'))->keyBy('code');
        $this->assertSame(12, $public()['vendor_pro_90d']['allowances']['active_listings']);
        $this->assertSame(1, $this->audit('marketplace.plan_created'));

        // Edit changes price; deactivate hides it; code cannot change.
        $plan = MarketplacePlan::where('code', 'vendor_pro_90d')->first();
        $this->actingAs($admin)->putJson(self::A."/plans/{$plan->id}", ['code' => 'other'])->assertStatus(422);
        $this->actingAs($admin)->putJson(self::A."/plans/{$plan->id}", ['reveal_limit' => 4])->assertStatus(422);
        $this->actingAs($admin)->putJson(self::A."/plans/{$plan->id}", ['price_paise' => 300000, 'name' => 'Vendor Pro'])->assertOk();
        $this->assertSame(300000, $public()['vendor_pro_90d']['price_paise']);
        $this->actingAs($admin)->putJson(self::A."/plans/{$plan->id}", ['is_active' => false])->assertOk();
        $this->assertArrayNotHasKey('vendor_pro_90d', $public()->all());
        $this->assertSame(2, $this->audit('marketplace.plan_updated'));

        // Delete when never purchased; blocked when purchased.
        $this->actingAs($admin)->deleteJson(self::A."/plans/{$plan->id}")->assertOk();
        $this->assertNull(MarketplacePlan::find($plan->id));
        $bought = MarketplacePlan::where('code', 'vendor_lite_30d')->first();
        MarketplaceOrder::create(['plan_id' => $bought->id, 'audience' => 'vendor', 'user_id' => $admin->id, 'amount_paise' => 49900, 'currency' => 'INR', 'status' => 'paid', 'provider' => 'sandbox']);
        $this->actingAs($admin)->deleteJson(self::A."/plans/{$bought->id}")->assertStatus(409)->assertJsonPath('error.code', 'has_history');
        $this->assertSame(1, $this->audit('marketplace.plan_deleted'));
    }

    public function test_the_last_active_plan_of_an_audience_cannot_be_turned_off(): void
    {
        $admin = $this->staff('super_admin');
        $customer = MarketplacePlan::where('audience', 'customer')->first();
        $this->actingAs($admin)->putJson(self::A."/plans/{$customer->id}", ['is_active' => false])->assertStatus(409);
        $this->assertTrue($customer->fresh()->is_active);
    }

    public function test_orders_search_and_filters_and_the_vendor_pricing_page_reads_plans_from_the_database(): void
    {
        $o = $this->makeUser(['tenant'], ['name' => 'Priya Nair']);
        $v = $this->vendor($o, 'verified', false, 'Orchid Pantry');
        $lite = MarketplacePlan::where('code', 'vendor_lite_30d')->first();
        $paid = MarketplaceOrder::create(['plan_id' => $lite->id, 'audience' => 'vendor', 'user_id' => $o->id, 'vendor_id' => $v->id, 'amount_paise' => 49900, 'currency' => 'INR', 'status' => 'paid', 'provider' => 'sandbox', 'provider_order_id' => 'order_ABC123']);
        MarketplaceOrder::create(['plan_id' => $lite->id, 'audience' => 'vendor', 'user_id' => $o->id, 'amount_paise' => 49900, 'currency' => 'INR', 'status' => 'failed', 'provider' => 'sandbox']);
        $billing = $this->staff('billing');
        $get = fn (string $qs) => $this->actingAs($billing)->getJson(self::A."/billing/orders?$qs")->assertOk()->json('data');
        $this->assertCount(2, $get(''));
        $this->assertCount(1, $get('status=paid'));
        $this->assertCount(1, $get('q=orchid'));
        $this->assertCount(2, $get('q=priya'));
        $this->assertCount(1, $get('q=ABC123'));
        $this->assertCount(1, $get("vendor_id={$v->id}"));
        $this->assertCount(2, $get('plan=vendor_lite_30d'));
        $this->assertCount(0, $get('plan=vendor_30d'));
        $this->assertCount(2, $get('from='.now()->toDateString().'&to='.now()->toDateString()));
        $this->assertCount(0, $get('to='.now()->subDays(2)->toDateString()));
        $this->assertSame($paid->uuid, $this->actingAs($billing)->getJson(self::A."/billing/orders/{$paid->uuid}")->assertOk()->json('data.id'));

        // A plan edit is what the vendor pricing page shows.
        MarketplacePlan::where('code', 'vendor_30d')->update(['price_paise' => 123400]);
        $this->actingAs($o)->getJson("/api/v1/vendor/businesses/{$v->id}/billing")->assertOk()
            ->assertJsonPath('data.plans.0.price_paise', 123400);
    }

    public function test_manual_access_grant_and_revoke_change_the_public_view_and_are_audited(): void
    {
        $o = $this->makeUser(['tenant']);
        $v = $this->vendor($o, 'verified', false);
        $this->listing($v, 'published');
        $billing = $this->staff('billing');
        $count = fn () => collect($this->getJson('/api/v1/marketplace/categories')->json('data'))->firstWhere('slug', 'pg-rentals')['listing_count'];
        $this->assertSame(0, $count());
        $id = $this->actingAs($billing)->postJson(self::A."/vendors/{$v->id}/entitlements", ['reason' => 'Pilot vendor', 'days' => 30, 'listing_limit' => 5, 'banner_limit' => 1])->assertCreated()->json('data.entitlement.id');
        $this->assertSame(1, $count());
        $this->assertSame(1, $this->audit('marketplace.entitlement_granted'));

        $this->actingAs($billing)->postJson(self::A."/vendors/{$v->id}/entitlements/$id/revoke", [])->assertStatus(422);
        $this->actingAs($billing)->postJson(self::A."/vendors/{$v->id}/entitlements/$id/revoke", ['reason' => 'Granted by mistake'])->assertOk();
        $this->assertSame(0, $count());
        $this->assertSame('revoked', VendorEntitlement::find($id)->status);
        $this->assertSame(1, $this->audit('marketplace.entitlement_revoked'));
        $this->actingAs($billing)->postJson(self::A."/vendors/{$v->id}/entitlements/$id/revoke", ['reason' => 'Granted by mistake'])->assertStatus(409);

        // A paid window is not switched off here, and an entitlement of another vendor is a 404.
        $other = $this->vendor($o, 'verified', false);
        $order = MarketplaceOrder::create(['plan_id' => MarketplacePlan::where('audience', 'vendor')->value('id'), 'audience' => 'vendor', 'user_id' => $o->id, 'vendor_id' => $other->id, 'amount_paise' => 100, 'currency' => 'INR', 'status' => 'paid', 'provider' => 'sandbox']);
        $paid = VendorEntitlement::create(['vendor_id' => $other->id, 'status' => 'active', 'source' => 'purchase', 'order_id' => $order->id, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(10), 'listing_limit' => 1, 'banner_limit' => 0]);
        $this->actingAs($billing)->postJson(self::A."/vendors/{$other->id}/entitlements/{$paid->id}/revoke", ['reason' => 'Trying to cancel'])->assertStatus(409);
        $this->actingAs($billing)->postJson(self::A."/vendors/{$v->id}/entitlements/{$paid->id}/revoke", ['reason' => 'Wrong vendor'])->assertNotFound();
    }

    public function test_audit_log_can_be_filtered_by_action_prefix(): void
    {
        $admin = $this->staff('super_admin');
        $v = $this->vendor($this->makeUser(['tenant']), 'submitted');
        $this->actingAs($admin)->postJson(self::A."/vendors/{$v->id}/verify")->assertOk();
        $rows = $this->actingAs($admin)->getJson('/api/v1/admin/audit-log?action=marketplace.vendor_')->assertOk()->json('data');
        $this->assertNotEmpty($rows);
        $this->assertSame('marketplace.vendor_verified', $rows[0]['action']);
        $this->actingAs($admin)->getJson('/api/v1/admin/audit-log?action=nothing.here')->assertOk()->assertJsonCount(0, 'data');
    }
}
