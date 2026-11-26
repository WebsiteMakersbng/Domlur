<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CatalogBanner;
use App\Models\CatalogCategory;
use App\Models\CatalogListing;
use App\Models\City;
use App\Models\Locality;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorEntitlement;
use App\Rules\SafeBannerUrl;
use App\Services\Marketplace\EntitlementService;
use Database\Seeders\MarketplaceCategorySeeder;
use Database\Seeders\MarketplaceDemoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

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

    public function test_listing_photo_is_private_until_approved_and_a_replacement_is_reviewed(): void
    {
        $owner = $this->makeUser(['user']);
        $vendor = $this->vendor($owner);
        $moderator = $this->staff('moderator');
        $other = $this->makeUser(['user']);
        $support = $this->staff('support');
        $base = "/api/v1/vendor/businesses/{$vendor->id}/listings";
        $fields = ['category' => 'pg-rentals', 'title' => 'Fictional photo listing', 'attributes' => '{"monthly_rent":12500,"meals_included":true}'];
        $accept = ['Accept' => 'application/json'];
        $first = UploadedFile::fake()->image('flat.jpg', 640, 480);
        $second = UploadedFile::fake()->image('updated-flat.png', 800, 600);

        $this->actingAs($owner)->post($base, $fields + ['photo' => UploadedFile::fake()->create('invalid.svg', 1, 'image/svg+xml')], $accept)
            ->assertUnprocessable()->assertJsonValidationErrors(['photo'], 'error.fields');
        $data = $this->post($base, $fields + ['photo' => $first], $accept)->assertCreated()
            ->assertJsonPath('data.attributes.monthly_rent', 12500)
            ->assertJsonPath('data.attributes.meals_included', true)
            ->assertJsonMissingPath('data.photo_path')
            ->json('data');
        $id = $data['id'];
        $public = "/api/v1/marketplace/listings/{$data['slug']}";
        $staff = "/api/v1/admin/marketplace/listings/$id";
        $this->assertSame($first->get(), $this->get('/api/v1'.$data['photo_url'])->assertOk()->streamedContent());
        $this->actingAs($other)->getJson("$base/$id/photo")->assertNotFound();
        $this->actingAs($owner)->postJson("$base/$id/submit")->assertOk();
        $this->getJson($public)->assertNotFound();
        $this->getJson("$public/photo")->assertNotFound();
        $this->actingAs($support)->getJson("$staff/photo")->assertForbidden();

        $queue = $this->actingAs($moderator)->getJson('/api/v1/admin/marketplace/listings/queue')->assertOk()
            ->assertJsonPath('data.0.locality', 'Domlur')->json('data.0');
        $this->assertSame(12500, collect($queue['attributes'])->firstWhere('key', 'monthly_rent')['value']);
        $this->assertSame($first->get(), $this->get('/api/v1'.$queue['photo_url'])->assertOk()->streamedContent());
        $this->postJson("$staff/approve")->assertOk();
        $originalUrl = $this->getJson($public)->assertOk()->assertJsonMissingPath('data.photo_path')->json('data.photo_url');
        $this->assertSame($first->get(), $this->get('/api/v1'.$originalUrl)->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')->streamedContent());

        $this->actingAs($owner)->post("$base/$id", ['_method' => 'PUT', 'photo' => $second], $accept)
            ->assertOk()->assertJsonPath('data.revision_pending', true);
        $this->putJson("$base/$id", ['title' => 'Fictional photo listing edit'])->assertOk();
        $this->getJson($public)->assertOk()->assertJsonPath('data.photo_url', $originalUrl);
        $this->assertSame($first->get(), $this->get('/api/v1'.$originalUrl)->assertOk()->streamedContent());

        $revision = $this->actingAs($moderator)->getJson('/api/v1/admin/marketplace/listings/queue')->assertOk()
            ->assertJsonPath('data.0.kind', 'revision')->json('data.0');
        $this->assertSame($second->get(), $this->get('/api/v1'.$revision['photo_url'])->assertOk()->streamedContent());
        $this->postJson("/api/v1/admin/marketplace/listing-revisions/{$revision['id']}/approve")->assertOk();
        $this->getJson('/api/v1'.$revision['photo_url'])->assertNotFound();
        $publishedUrl = $this->getJson($public)->assertOk()->json('data.photo_url');
        $this->assertNotSame($originalUrl, $publishedUrl);
        $this->assertSame($second->get(), $this->get('/api/v1'.$publishedUrl)->assertOk()
            ->assertHeader('Content-Type', 'image/png')->streamedContent());
        $this->postJson("$staff/stop", ['reason' => 'Test listing is no longer available.'])->assertOk();
        $this->getJson('/api/v1'.$publishedUrl)->assertNotFound();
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
        $svc = app(EntitlementService::class);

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

    public function test_submitting_a_listing_notifies_the_vendor_and_alerts_reviewers_only(): void
    {
        $o = $this->makeUser(['user']);
        $v = $this->vendor($o);
        $l = $this->listing($v, 'draft');
        $mod = $this->staff('moderator');
        $billing = $this->staff('billing');

        $this->actingAs($o)->postJson("/api/v1/vendor/businesses/{$v->id}/listings/{$l->id}/submit")->assertOk();

        $this->assertDatabaseHas('notifications', ['user_id' => $o->id, 'title' => 'Listing submitted']);
        $this->assertDatabaseHas('notifications', ['user_id' => $mod->id, 'title' => 'New listing to review']);
        $this->assertDatabaseMissing('notifications', ['user_id' => $billing->id, 'title' => 'New listing to review']);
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

        $this->assertTrue(Carbon::parse($res->json('data.entitlement.starts_at'))->equalTo($currentEnd));
        $this->assertTrue(Carbon::parse($res->json('data.entitlement.ends_at'))->equalTo($currentEnd->copy()->addDays(30)));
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
        $log = AuditLog::where('action', 'marketplace.entitlement_granted')->first();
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

        $actions = AuditLog::orderBy('id')->pluck('action')->all();
        $this->assertSame(['marketplace.vendor_verified', 'marketplace.entitlement_granted', 'marketplace.vendor_suspended'], $actions);
        // the trail never stores a contact value
        $this->assertStringNotContainsString('9811122233', json_encode(AuditLog::all()->toArray()));
    }

    public function test_the_demo_seeder_refuses_to_run_in_production_and_is_not_part_of_the_default_seed(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $users = User::count();

        // Called directly: the `db:seed` command itself asks for confirmation in production, which would
        // mask the seeder's own guard. The guard under test is inside the seeder.
        (new MarketplaceDemoSeeder)->run();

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
        $held = Cache::lock('marketplace:banner-placement:home_top', 30);
        $this->assertTrue($held->get());
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/banners/{$banner->id}/approve")->assertStatus(503)->assertJsonPath('error.code', 'busy');
        $this->assertSame('pending', $banner->fresh()->status);
        $held->release();

        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/banners/{$banner->id}/approve")->assertOk();
        $free = Cache::lock('marketplace:banner-placement:home_top', 5);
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
        $rule = new SafeBannerUrl;
        $passes = fn (string $u) => ! Validator::make(['u' => $u], ['u' => [$rule]])->fails();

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
        $other = City::create(['name' => 'Chennai', 'slug' => 'chennai', 'is_active' => true]);
        $far = Locality::create(['city_id' => $other->id, 'slug' => 'tnagar', 'name' => 'T Nagar']);
        $near = Locality::create(['city_id' => $this->domlur->city_id, 'slug' => 'indiranagar', 'name' => 'Indiranagar']);

        $base = "/api/v1/vendor/businesses/{$v->id}/listings";
        $this->actingAs($owner)->postJson($base, ['category' => 'pg-rentals', 'title' => 'Far away PG', 'locality_id' => $far->id])->assertStatus(422);
        $this->actingAs($owner)->postJson($base, ['category' => 'pg-rentals', 'title' => 'Nearby PG', 'locality_id' => $near->id])->assertCreated();

        $draft = $this->listing($v, 'draft');
        $this->actingAs($owner)->putJson("$base/{$draft->id}", ['locality_id' => $far->id])->assertStatus(422);
        $this->actingAs($owner)->putJson("$base/{$draft->id}", ['locality_id' => $near->id])->assertOk();
    }

    // ---- audit 2026-11-25: vendor chunks 2, 3, 4 ------------------------------

    public function test_a_refused_profile_edit_changes_nothing(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);

        // Clearing both contact channels is refused, and neither the contact nor the staged name was written.
        $this->actingAs($owner)->putJson("/api/v1/vendor/businesses/{$v->id}", ['name' => 'Renamed while invalid', 'phone' => null, 'email' => null])
            ->assertStatus(422)->assertJsonValidationErrors(['phone'], 'error.fields');
        $v->refresh();
        $this->assertSame('9811122233', $v->contact->phone);
        $this->assertSame('owner@biz.example', $v->contact->email);
        $this->assertNull($v->pending_profile);

        // Clearing one channel while the other stays is fine.
        $this->actingAs($owner)->putJson("/api/v1/vendor/businesses/{$v->id}", ['phone' => null])->assertOk()
            ->assertJsonPath('data.vendor.contact.phone', null)->assertJsonPath('data.vendor.contact.email', 'owner@biz.example');
        $this->actingAs($owner)->putJson("/api/v1/vendor/businesses/{$v->id}", ['email' => null])->assertStatus(422);
        $this->assertSame('owner@biz.example', $v->fresh()->contact->email);

        // Field validation on the profile.
        $this->actingAs($owner)->putJson("/api/v1/vendor/businesses/{$v->id}", ['name' => 'X'])->assertStatus(422);
        $this->actingAs($owner)->putJson("/api/v1/vendor/businesses/{$v->id}", ['email' => 'not-an-email'])->assertStatus(422);
        $this->actingAs($owner)->putJson("/api/v1/vendor/businesses/{$v->id}", ['locality_id' => 999999])->assertStatus(422);
    }

    public function test_a_verified_vendor_can_withdraw_a_staged_name_change(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $approved = $v->name;
        $url = "/api/v1/vendor/businesses/{$v->id}";

        $this->actingAs($owner)->putJson($url, ['name' => 'Fictional New Name', 'description' => 'A business'])->assertOk()
            ->assertJsonPath('data.vendor.pending_profile', ['name' => 'Fictional New Name']);
        // Saving other fields with the staged name keeps it staged.
        $this->actingAs($owner)->putJson($url, ['name' => 'Fictional New Name', 'phone' => '9811100000'])->assertOk()
            ->assertJsonPath('data.vendor.pending_profile.name', 'Fictional New Name');
        // Sending the approved name again withdraws the change, so staff have nothing left to review.
        $this->actingAs($owner)->putJson($url, ['name' => $approved])->assertOk()->assertJsonPath('data.vendor.pending_profile', null);
        $this->assertNull($v->fresh()->pending_profile_at);
        $this->assertSame($approved, $v->fresh()->name);
    }

    public function test_another_vendor_cannot_read_change_submit_or_delete_a_listing(): void
    {
        $a = $this->makeUser(['user']);
        $b = $this->makeUser(['user']);
        $va = $this->vendor($a);
        $vb = $this->vendor($b);
        $draft = $this->listing($va, 'draft', ['photo_path' => 'catalog-listing-photos/a.jpg']);
        Storage::disk('local')->put('catalog-listing-photos/a.jpg', 'fake');

        $this->actingAs($b);
        foreach (["/api/v1/vendor/businesses/{$va->id}/listings/{$draft->id}", "/api/v1/vendor/businesses/{$vb->id}/listings/{$draft->id}"] as $url) {
            $this->getJson($url)->assertNotFound();
            $this->getJson("$url/photo")->assertNotFound();
            $this->putJson($url, ['title' => 'Taken over'])->assertNotFound();
            $this->postJson("$url/submit")->assertNotFound();
            $this->postJson("$url/archive")->assertNotFound();
            $this->deleteJson($url)->assertNotFound();
        }
        $this->putJson("/api/v1/vendor/businesses/{$va->id}", ['name' => 'Taken over'])->assertNotFound();

        $fresh = $draft->fresh();
        $this->assertSame('draft', $fresh->status);
        $this->assertNotSame('Taken over', $fresh->title);
        Storage::disk('local')->assertExists('catalog-listing-photos/a.jpg');
    }

    public function test_drafts_pending_rejected_and_archived_listings_are_never_public(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $before = $this->publicCount('pg-rentals');
        $hidden = collect(['draft', 'pending', 'rejected', 'archived', 'paused'])->map(fn ($s) => $this->listing($v, $s));
        $live = $this->listing($v, 'published');

        $this->assertSame($before + 1, $this->publicCount('pg-rentals'));
        foreach ($hidden as $l) {
            $this->getJson("/api/v1/marketplace/listings/{$l->slug}")->assertNotFound();
        }
        $this->getJson("/api/v1/marketplace/listings/{$live->slug}")->assertOk();
        $slugs = collect($this->getJson('/api/v1/marketplace/listings?category=pg-rentals&per_page=50')->assertOk()->json('data'))->pluck('slug');
        $this->assertTrue($slugs->contains($live->slug));
        $this->assertFalse($slugs->intersect($hidden->pluck('slug'))->isNotEmpty());
    }

    public function test_requested_changes_show_the_reason_and_the_listing_can_be_fixed_and_resubmitted(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $mod = $this->staff('moderator');
        $base = "/api/v1/vendor/businesses/{$v->id}/listings";
        $id = $this->actingAs($owner)->postJson($base, ['category' => 'pg-rentals', 'title' => 'Fictional Lotus PG'])->assertCreated()
            ->assertJsonPath('data.status', 'draft')->json('data.id');
        $this->actingAs($owner)->postJson("$base/$id/submit")->assertOk()->assertJsonPath('data.status', 'pending');
        $this->actingAs($owner)->putJson("$base/$id", ['title' => 'Locked'])->assertStatus(409)->assertJsonPath('error.code', 'locked');

        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/listings/$id/request-changes", ['reason' => 'Add the monthly rent please.'])->assertOk();

        $row = collect($this->actingAs($owner)->getJson($base)->assertOk()->json('data'))->firstWhere('id', $id);
        $this->assertSame('rejected', $row['status']);
        $this->assertSame('Add the monthly rent please.', $row['review_reason']);
        // A rejected listing is resubmitted by editing it; submitting it untouched explains that.
        $this->actingAs($owner)->postJson("$base/$id/submit")->assertStatus(409)
            ->assertJsonPath('error.message', fn ($m) => str_contains($m, 'Edit it'));
        $this->getJson('/api/v1/marketplace/listings/'.CatalogListing::find($id)->slug)->assertNotFound();

        $this->actingAs($owner)->putJson("$base/$id", ['attributes' => ['monthly_rent' => 9000]])->assertOk()
            ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.review_reason', null);
        $this->actingAs($owner)->postJson("$base/$id/submit")->assertOk()->assertJsonPath('data.status', 'pending');
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/listings/$id/approve")->assertOk();
        $this->getJson('/api/v1/marketplace/listings/'.CatalogListing::find($id)->slug)->assertOk();
    }

    public function test_a_rejected_change_to_a_live_listing_shows_its_reason_to_the_vendor(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $l = $this->listing($v, 'published');
        $mod = $this->staff('moderator');
        $url = "/api/v1/vendor/businesses/{$v->id}/listings/{$l->id}";

        $this->actingAs($owner)->putJson($url, ['summary' => 'Call 98111 22233'])->assertOk()->assertJsonPath('data.revision_pending', true);
        $rev = $l->revisions()->first();
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/listing-revisions/{$rev->id}/reject", ['reason' => 'No phone numbers in the summary.'])->assertOk();

        $this->actingAs($owner)->getJson($url)->assertOk()->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.has_pending_revision', false)
            ->assertJsonPath('data.revision_review_reason', 'No phone numbers in the summary.');
        // A new change replaces the note.
        $this->actingAs($owner)->putJson($url, ['summary' => 'Clean summary'])->assertOk();
        $this->actingAs($owner)->getJson($url)->assertJsonPath('data.revision_review_reason', null)->assertJsonPath('data.has_pending_revision', true);
    }

    public function test_listing_create_validates_required_fields_and_lengths(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $base = "/api/v1/vendor/businesses/{$v->id}/listings";
        $this->actingAs($owner);

        $this->postJson($base, [])->assertStatus(422)->assertJsonValidationErrors(['category', 'title'], 'error.fields');
        $this->postJson($base, ['category' => 'pg-rentals', 'title' => 'ab'])->assertStatus(422);
        $this->postJson($base, ['category' => 'pg-rentals', 'title' => str_repeat('a', 161)])->assertStatus(422);
        $this->postJson($base, ['category' => 'pg-rentals', 'title' => 'Fine title', 'summary' => str_repeat('a', 281)])->assertStatus(422);
        $this->postJson($base, ['category' => 'pg-rentals', 'title' => 'Fine title', 'description' => str_repeat('a', 5001)])->assertStatus(422);
        $this->postJson($base, ['category' => 'pg-rentals', 'title' => 'Fine title', 'attributes' => ['no_such_field' => 1]])->assertStatus(422);
        $this->postJson($base, ['category' => 'pg-rentals', 'title' => 'Fine title', 'attributes' => ['monthly_rent' => 'lots']])->assertStatus(422);
        $this->assertSame(0, CatalogListing::where('vendor_id', $v->id)->count());

        // Title is required on edit too when sent.
        $draft = $this->listing($v);
        $this->putJson("$base/{$draft->id}", ['title' => ''])->assertStatus(422);
    }

    public function test_listing_photo_type_and_size_limits(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $base = "/api/v1/vendor/businesses/{$v->id}/listings";
        $accept = ['Accept' => 'application/json'];
        $fields = ['category' => 'pg-rentals', 'title' => 'Fictional photo checks'];
        $this->actingAs($owner);

        $bad = [
            UploadedFile::fake()->create('brochure.pdf', 100, 'application/pdf'),
            UploadedFile::fake()->create('vector.svg', 1, 'image/svg+xml'),
            UploadedFile::fake()->image('anim.gif', 100, 100),
            UploadedFile::fake()->image('huge.jpg', 800, 600)->size(5121),
            UploadedFile::fake()->image('giant.png', 6001, 10),
        ];
        foreach ($bad as $file) {
            $this->post($base, $fields + ['photo' => $file], $accept)->assertStatus(422)->assertJsonValidationErrors(['photo'], 'error.fields');
        }
        $this->assertSame(0, CatalogListing::where('vendor_id', $v->id)->count());
        $this->assertSame([], Storage::disk('local')->allFiles('catalog-listing-photos'));

        $id = $this->post($base, $fields + ['photo' => UploadedFile::fake()->image('ok.webp', 800, 600)], $accept)->assertCreated()->json('data.id');
        $draft = CatalogListing::find($id);
        Storage::disk('local')->assertExists($draft->photo_path);

        // A bad replacement keeps the current photo.
        $this->post("$base/$id", ['_method' => 'PUT', 'photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], $accept)->assertStatus(422);
        $this->assertSame($draft->photo_path, $draft->fresh()->photo_path);
    }

    public function test_a_draft_photo_can_be_removed_but_a_live_photo_only_replaced(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $base = "/api/v1/vendor/businesses/{$v->id}/listings";
        $accept = ['Accept' => 'application/json'];
        $this->actingAs($owner);

        $id = $this->post($base, ['category' => 'pg-rentals', 'title' => 'Fictional removable photo', 'photo' => UploadedFile::fake()->image('a.jpg', 640, 480)], $accept)
            ->assertCreated()->json('data.id');
        $path = CatalogListing::find($id)->photo_path;
        $this->putJson("$base/$id", ['remove_photo' => true])->assertOk()->assertJsonPath('data.photo_url', null);
        $this->assertNull(CatalogListing::find($id)->photo_path);
        Storage::disk('local')->assertMissing($path);
        // A new photo and "remove" in one request contradict each other.
        $this->post("$base/$id", ['_method' => 'PUT', 'remove_photo' => '1', 'photo' => UploadedFile::fake()->image('b.jpg', 640, 480)], $accept)->assertStatus(422);

        $live = $this->listing($v, 'published', ['photo_path' => 'catalog-listing-photos/live.jpg']);
        Storage::disk('local')->put('catalog-listing-photos/live.jpg', 'fake');
        $this->putJson("$base/{$live->id}", ['remove_photo' => true])->assertStatus(422)->assertJsonValidationErrors(['remove_photo'], 'error.fields');
        $this->assertSame('catalog-listing-photos/live.jpg', $live->fresh()->photo_path);
        $this->assertSame(0, $live->revisions()->count());
    }

    public function test_a_suspended_vendor_cannot_create_edit_submit_resume_or_delete_listings(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner, 'suspended');
        $draft = $this->listing($v, 'draft');
        $archived = $this->listing($v, 'archived');
        $base = "/api/v1/vendor/businesses/{$v->id}/listings";
        $this->actingAs($owner);

        $this->postJson($base, ['category' => 'pg-rentals', 'title' => 'Not allowed'])->assertForbidden()->assertJsonPath('error.code', 'vendor_suspended');
        $this->putJson("$base/{$draft->id}", ['title' => 'Not allowed'])->assertForbidden();
        $this->postJson("$base/{$draft->id}/submit")->assertForbidden();
        $this->deleteJson("$base/{$draft->id}")->assertForbidden();
        $this->postJson("$base/{$archived->id}/restore")->assertForbidden();
        $this->putJson("/api/v1/vendor/businesses/{$v->id}", ['name' => 'Not allowed'])->assertForbidden();
        $this->assertSame('draft', $draft->fresh()->status);
        $this->assertNotNull($draft->fresh());
        // Reading is still allowed.
        $this->getJson($base)->assertOk();
    }

    public function test_unverified_vendors_keep_drafts_private_and_cannot_publish(): void
    {
        $owner = $this->makeUser(['user']);
        foreach (['draft', 'submitted', 'rejected'] as $status) {
            $v = $this->vendor($owner, $status);
            $l = $this->listing($v, 'draft');
            $this->actingAs($owner)->postJson("/api/v1/vendor/businesses/{$v->id}/listings/{$l->id}/submit")
                ->assertForbidden()->assertJsonPath('error.code', 'vendor_not_verified');
            $this->assertSame('draft', $l->fresh()->status);
            $v->members()->detach();
        }
    }

    public function test_a_vendor_can_delete_only_listings_that_never_reached_customers(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $base = "/api/v1/vendor/businesses/{$v->id}/listings";
        $this->actingAs($owner);

        $draft = $this->listing($v, 'draft', ['photo_path' => 'catalog-listing-photos/d.jpg']);
        Storage::disk('local')->put('catalog-listing-photos/d.jpg', 'fake');
        $this->deleteJson("$base/{$draft->id}")->assertOk()->assertJsonPath('data.deleted', true);
        $this->assertNull(CatalogListing::find($draft->id));
        Storage::disk('local')->assertMissing('catalog-listing-photos/d.jpg');
        $this->assertDatabaseHas('audit_logs', ['action' => 'marketplace.listing_deleted']);

        $this->deleteJson("$base/{$this->listing($v, 'rejected')->id}")->assertOk();

        foreach (['published', 'pending', 'paused'] as $status) {
            $l = $this->listing($v, $status);
            $this->deleteJson("$base/{$l->id}")->assertStatus(409)->assertJsonPath('error.code', 'invalid_state');
            $this->assertNotNull($l->fresh());
        }

        // Archived after customers saw it: the history is kept, so it stays archived.
        $old = $this->listing($v, 'archived');
        DB::table('catalog_listing_daily_views')->insert(['listing_id' => $old->id, 'day' => now()->toDateString(), 'views' => 3]);
        $this->deleteJson("$base/{$old->id}")->assertStatus(409)->assertJsonPath('error.code', 'has_history');
        $this->assertNotNull($old->fresh());
        $this->deleteJson("$base/{$this->listing($v, 'archived')->id}")->assertOk();
    }

    public function test_archived_listings_do_not_count_toward_the_listing_cap(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $base = "/api/v1/vendor/businesses/{$v->id}/listings";
        foreach (range(1, 100) as $i) {
            $this->listing($v, $i === 1 ? 'draft' : 'archived');
        }
        $this->actingAs($owner)->postJson($base, ['category' => 'pg-rentals', 'title' => 'Still room'])->assertCreated();
        CatalogListing::where('vendor_id', $v->id)->where('status', 'archived')->limit(98)->update(['status' => 'draft']);
        $this->actingAs($owner)->postJson($base, ['category' => 'pg-rentals', 'title' => 'No room'])->assertStatus(422)
            ->assertJsonPath('error.code', 'too_many_listings');
    }

    public function test_a_listing_whose_category_was_archived_cannot_be_submitted(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $l = $this->listing($v, 'draft');
        CatalogCategory::where('slug', 'pg-rentals')->update(['archived_at' => now()]);

        $this->actingAs($owner)->postJson("/api/v1/vendor/businesses/{$v->id}/listings/{$l->id}/submit")
            ->assertStatus(422)->assertJsonPath('error.code', 'category_unavailable');
        $this->assertSame('draft', $l->fresh()->status);
    }

    // ---- photo gallery -----------------------------------------------------

    public function test_a_service_can_be_created_with_several_photos_and_the_first_is_the_cover(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $base = "/api/v1/vendor/businesses/{$v->id}/listings";
        $this->actingAs($owner);

        $res = $this->post($base, ['category' => 'pg-rentals', 'title' => 'Fictional gallery stay', 'photos' => [
            UploadedFile::fake()->image('a.jpg', 640, 480), UploadedFile::fake()->image('b.png', 640, 480), UploadedFile::fake()->image('c.webp', 640, 480),
        ]], ['Accept' => 'application/json'])->assertCreated();

        $l = CatalogListing::find($res->json('data.id'));
        $this->assertCount(3, $l->photoGallery());
        $this->assertSame($l->photoGallery()[0], $l->photo_path);
        $this->assertCount(3, $res->json('data.photo_urls'));
        foreach ($l->photoGallery() as $i => $path) {
            Storage::disk('local')->assertExists($path);
            $this->get("$base/{$l->id}/photo?i=$i")->assertOk();
        }
        $this->get("$base/{$l->id}/photo?i=3")->assertNotFound();
        $this->get("$base/{$l->id}/photo?i=-1")->assertNotFound();
    }

    public function test_more_than_eight_photos_or_a_bad_file_is_refused_and_nothing_is_kept(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $base = "/api/v1/vendor/businesses/{$v->id}/listings";
        $accept = ['Accept' => 'application/json'];
        $this->actingAs($owner);

        $nine = array_map(fn ($i) => UploadedFile::fake()->image("p$i.jpg", 320, 240), range(1, 9));
        $this->post($base, ['category' => 'pg-rentals', 'title' => 'Fictional too many photos', 'photos' => $nine], $accept)->assertStatus(422);
        $this->post($base, ['category' => 'pg-rentals', 'title' => 'Fictional bad photo', 'photos' => [
            UploadedFile::fake()->image('ok.jpg', 320, 240), UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'),
        ]], $accept)->assertStatus(422)->assertJsonValidationErrors(['photos.1'], 'error.fields');
        $this->assertSame(0, CatalogListing::count());
        $this->assertSame([], Storage::disk('local')->allFiles('catalog-listing-photos'));

        // Adding to a full gallery is refused too, and the gallery stays as it was.
        $id = $this->post($base, ['category' => 'pg-rentals', 'title' => 'Fictional full gallery', 'photos' => array_slice($nine, 0, 8)], $accept)->json('data.id');
        $before = CatalogListing::find($id)->photoGallery();
        $this->post("$base/$id", ['_method' => 'PUT', 'photos' => [UploadedFile::fake()->image('extra.jpg', 320, 240)]], $accept)->assertStatus(422);
        $this->assertSame($before, CatalogListing::find($id)->photoGallery());
        $this->assertCount(8, Storage::disk('local')->allFiles('catalog-listing-photos'));
    }

    public function test_a_draft_gallery_can_be_reordered_trimmed_and_extended_in_one_save(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $base = "/api/v1/vendor/businesses/{$v->id}/listings";
        $accept = ['Accept' => 'application/json'];
        $this->actingAs($owner);
        $id = $this->post($base, ['category' => 'pg-rentals', 'title' => 'Fictional reorder', 'photos' => [
            UploadedFile::fake()->image('a.jpg', 320, 240), UploadedFile::fake()->image('b.jpg', 320, 240), UploadedFile::fake()->image('c.jpg', 320, 240),
        ]], $accept)->json('data.id');
        [$a, $b, $c] = CatalogListing::find($id)->photoGallery();

        // Keep c then a (c becomes the cover), drop b, add one new photo at the end.
        $this->post("$base/$id", ['_method' => 'PUT', 'keep_photos' => [2, 0], 'photos' => [UploadedFile::fake()->image('d.jpg', 320, 240)]], $accept)->assertOk();
        $gallery = CatalogListing::find($id)->photoGallery();
        $this->assertSame([$c, $a], array_slice($gallery, 0, 2));
        $this->assertCount(3, $gallery);
        $this->assertSame($c, CatalogListing::find($id)->photo_path);
        Storage::disk('local')->assertMissing($b);

        // A new photo can be placed first and become the cover.
        $this->post("$base/$id", ['_method' => 'PUT', 'keep_photos' => json_encode(['n0', 0, 1, 2]), 'photos' => [UploadedFile::fake()->image('e.jpg', 320, 240)]], $accept)->assertOk();
        $gallery = CatalogListing::find($id)->photoGallery();
        $this->assertCount(4, $gallery);
        $this->assertNotContains($gallery[0], [$c, $a]);
        $this->assertSame($gallery[0], CatalogListing::find($id)->photo_path);
        $this->assertSame([$c, $a], array_slice($gallery, 1, 2));

        // A text-only edit leaves the photos alone; a stale position is refused.
        $this->putJson("$base/$id", ['title' => 'Fictional reorder, renamed'])->assertOk();
        $this->assertSame($gallery, CatalogListing::find($id)->photoGallery());
        $this->putJson("$base/$id", ['keep_photos' => [7]])->assertStatus(422)->assertJsonValidationErrors(['keep_photos'], 'error.fields');
    }

    public function test_a_live_gallery_change_waits_for_review_and_approval_swaps_the_photos(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $mod = $this->staff('moderator');
        $base = "/api/v1/vendor/businesses/{$v->id}/listings";
        $accept = ['Accept' => 'application/json'];
        Storage::disk('local')->put('catalog-listing-photos/live-1.jpg', 'one');
        Storage::disk('local')->put('catalog-listing-photos/live-2.jpg', 'two');
        $l = $this->listing($v, 'published', ['photo_paths' => ['catalog-listing-photos/live-1.jpg', 'catalog-listing-photos/live-2.jpg']]);

        // Drop the first live photo and add a new one: private until approved.
        $this->actingAs($owner)->post("$base/{$l->id}", ['_method' => 'PUT', 'keep_photos' => [1], 'photos' => [UploadedFile::fake()->image('new.jpg', 320, 240)]], $accept)->assertOk();
        $this->assertSame(['catalog-listing-photos/live-1.jpg', 'catalog-listing-photos/live-2.jpg'], $l->fresh()->photoGallery());
        $this->getJson("/api/v1/marketplace/listings/{$l->slug}")->assertJsonCount(2, 'data.photo_urls');
        $pending = $this->getJson("$base/{$l->id}")->json('data.pending_revision');
        $this->assertCount(2, $pending['photo_urls']);
        $this->get("$base/{$l->id}/photo?i=0")->assertOk();
        $this->assertSame('two', $this->get("$base/{$l->id}/photo?i=0")->streamedContent());

        $queue = $this->actingAs($mod)->getJson('/api/v1/admin/marketplace/listings/queue')->json('data');
        $this->assertCount(2, $queue[0]['photo_urls']);
        $rev = $l->revisions()->first();
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/listing-revisions/{$rev->id}/approve")->assertOk();

        $live = $l->fresh()->photoGallery();
        $this->assertSame('catalog-listing-photos/live-2.jpg', $live[0]);
        $this->assertCount(2, $live);
        $this->getJson("/api/v1/marketplace/listings/{$l->slug}")->assertJsonCount(2, 'data.photo_urls');
        $this->assertSame('two', $this->get("/api/v1/marketplace/listings/{$l->slug}/photo?i=0")->streamedContent());
        // The photo the change dropped is gone from storage.
        Storage::disk('local')->assertMissing('catalog-listing-photos/live-1.jpg');
    }

    public function test_a_rejected_gallery_change_keeps_the_live_photos_and_deletes_only_the_new_files(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $mod = $this->staff('moderator');
        $base = "/api/v1/vendor/businesses/{$v->id}/listings";
        Storage::disk('local')->put('catalog-listing-photos/live.jpg', 'live');
        $l = $this->listing($v, 'published', ['photo_path' => 'catalog-listing-photos/live.jpg']);

        $this->actingAs($owner)->post("$base/{$l->id}", ['_method' => 'PUT', 'photos' => [UploadedFile::fake()->image('new.jpg', 320, 240)]], ['Accept' => 'application/json'])->assertOk();
        $staged = $l->revisions()->first()->data['photo_paths'];
        $this->assertCount(2, $staged);

        $rev = $l->revisions()->first();
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/listing-revisions/{$rev->id}/reject", ['reason' => 'The new photo shows a phone number.'])->assertOk();
        $this->assertSame(['catalog-listing-photos/live.jpg'], $l->fresh()->photoGallery());
        Storage::disk('local')->assertExists('catalog-listing-photos/live.jpg');
        Storage::disk('local')->assertMissing($staged[1]);
    }

    public function test_photos_of_a_listing_that_is_not_public_are_never_served_publicly(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        Storage::disk('local')->put('catalog-listing-photos/d1.jpg', 'x');
        Storage::disk('local')->put('catalog-listing-photos/d2.jpg', 'y');
        $draft = $this->listing($v, 'draft', ['photo_paths' => ['catalog-listing-photos/d1.jpg', 'catalog-listing-photos/d2.jpg']]);

        $this->get("/api/v1/marketplace/listings/{$draft->slug}/photo?i=0")->assertNotFound();
        $this->get("/api/v1/marketplace/listings/{$draft->slug}/photo?i=1")->assertNotFound();
        // Another business owner cannot read them through the vendor routes either (hidden, as with every other business).
        $stranger = $this->makeUser(['user']);
        $this->vendor($stranger);
        $this->actingAs($stranger)->get("/api/v1/vendor/businesses/{$v->id}/listings/{$draft->id}/photo?i=1")->assertNotFound();
    }

    // ---- video -------------------------------------------------------------

    private function fakeVideo(string $name = 'tour.mp4', int $kb = 300, string $mime = 'video/mp4'): UploadedFile
    {
        return UploadedFile::fake()->create($name, $kb, $mime);
    }

    public function test_a_service_can_have_one_video_that_only_its_owner_sees_before_it_is_live(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $base = "/api/v1/vendor/businesses/{$v->id}/listings";
        $this->actingAs($owner);

        $res = $this->post($base, ['category' => 'pg-rentals', 'title' => 'Fictional video stay', 'video' => $this->fakeVideo()], ['Accept' => 'application/json'])->assertCreated();
        $l = CatalogListing::find($res->json('data.id'));
        $this->assertNotNull($l->video_path);
        Storage::disk('local')->assertExists($l->video_path);
        $this->assertNotNull($res->json('data.video_url'));
        $this->get("$base/{$l->id}/video")->assertOk();

        // Not public while it is a draft, and hidden from other businesses.
        $this->get("/api/v1/marketplace/listings/{$l->slug}/video")->assertNotFound();
        $stranger = $this->makeUser(['user']);
        $this->vendor($stranger);
        $this->actingAs($stranger)->get("$base/{$l->id}/video")->assertNotFound();
    }

    public function test_wrong_video_types_and_oversized_videos_are_refused_and_nothing_is_kept(): void
    {
        config(['marketplace.video.max_mb' => 1]);
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $base = "/api/v1/vendor/businesses/{$v->id}/listings";
        $accept = ['Accept' => 'application/json'];
        $this->actingAs($owner);

        $this->post($base, ['category' => 'pg-rentals', 'title' => 'Fictional gif video', 'video' => $this->fakeVideo('clip.gif', 100, 'image/gif')], $accept)
            ->assertStatus(422)->assertJsonPath('error.fields.video.0', 'Choose an MP4, WebM or MOV video.');
        $this->post($base, ['category' => 'pg-rentals', 'title' => 'Fictional big video', 'video' => $this->fakeVideo('big.mp4', 1500)], $accept)
            ->assertStatus(422)->assertJsonPath('error.fields.video.0', 'The video must be 1 MB or smaller.');
        $this->assertSame(0, CatalogListing::count());
        $this->assertSame([], Storage::disk('local')->allFiles('catalog-listing-videos'));

        foreach (['clip.webm' => 'video/webm', 'clip.mov' => 'video/quicktime'] as $name => $mime) {
            $this->post($base, ['category' => 'pg-rentals', 'title' => "Fictional $name", 'video' => $this->fakeVideo($name, 100, $mime)], $accept)->assertCreated();
        }
    }

    public function test_a_draft_video_can_be_replaced_or_removed_and_the_old_file_is_deleted(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $base = "/api/v1/vendor/businesses/{$v->id}/listings";
        $accept = ['Accept' => 'application/json'];
        $this->actingAs($owner);
        $id = $this->post($base, ['category' => 'pg-rentals', 'title' => 'Fictional replace video', 'video' => $this->fakeVideo()], $accept)->json('data.id');
        $first = CatalogListing::find($id)->video_path;

        $this->post("$base/$id", ['_method' => 'PUT', 'video' => $this->fakeVideo('second.mp4')], $accept)->assertOk();
        $second = CatalogListing::find($id)->video_path;
        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing($first);

        // A text-only edit keeps it; removing it deletes the file; a new video and "remove" together contradict.
        $this->putJson("$base/$id", ['title' => 'Fictional replace video, renamed'])->assertOk();
        $this->assertSame($second, CatalogListing::find($id)->video_path);
        $this->post("$base/$id", ['_method' => 'PUT', 'remove_video' => '1', 'video' => $this->fakeVideo('third.mp4')], $accept)->assertStatus(422);
        $this->putJson("$base/$id", ['remove_video' => true])->assertOk()->assertJsonPath('data.video_url', null);
        Storage::disk('local')->assertMissing($second);
    }

    public function test_a_video_added_to_a_live_service_waits_for_review_then_streams_publicly_with_seeking(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $mod = $this->staff('moderator');
        $base = "/api/v1/vendor/businesses/{$v->id}/listings";
        Storage::disk('local')->put('catalog-listing-photos/live.jpg', 'live');
        $l = $this->listing($v, 'published', ['photo_path' => 'catalog-listing-photos/live.jpg']);

        $this->actingAs($owner)->post("$base/{$l->id}", ['_method' => 'PUT', 'video' => $this->fakeVideo()], ['Accept' => 'application/json'])->assertOk();
        $this->assertNull($l->fresh()->video_path);
        $this->get("/api/v1/marketplace/listings/{$l->slug}/video")->assertNotFound();
        $this->assertNotNull($this->getJson("$base/{$l->id}")->json('data.pending_revision.video_url'));
        $queue = $this->actingAs($mod)->getJson('/api/v1/admin/marketplace/listings/queue')->json('data');
        $this->assertNotNull($queue[0]['video_url']);
        $rev = $l->revisions()->first();
        $this->actingAs($mod)->get("/api/v1/admin/marketplace/listing-revisions/{$rev->id}/video")->assertOk();

        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/listing-revisions/{$rev->id}/approve")->assertOk();
        $path = $l->fresh()->video_path;
        $this->assertNotNull($path);
        $this->getJson("/api/v1/marketplace/listings/{$l->slug}")->assertJsonPath('data.video_url', fn ($url) => str_contains((string) $url, "/marketplace/listings/{$l->slug}/video"));
        Storage::disk('local')->put($path, str_repeat('v', 1000)); // fake uploads are empty; seeking needs real bytes
        $this->get("/api/v1/marketplace/listings/{$l->slug}/video")->assertOk()->assertHeader('Accept-Ranges', 'bytes');
        $this->get("/api/v1/marketplace/listings/{$l->slug}/video", ['Range' => 'bytes=0-99'])->assertStatus(206)->assertHeader('Content-Length', '100');
    }

    public function test_a_rejected_video_change_keeps_the_live_video_and_deletes_only_the_new_file(): void
    {
        $owner = $this->makeUser(['user']);
        $v = $this->vendor($owner);
        $mod = $this->staff('moderator');
        $base = "/api/v1/vendor/businesses/{$v->id}/listings";
        Storage::disk('local')->put('catalog-listing-videos/live.mp4', 'live video');
        $l = $this->listing($v, 'published', ['video_path' => 'catalog-listing-videos/live.mp4']);

        $this->actingAs($owner)->post("$base/{$l->id}", ['_method' => 'PUT', 'video' => $this->fakeVideo('new.mp4')], ['Accept' => 'application/json'])->assertOk();
        $staged = $l->revisions()->first()->data['video_path'];
        $this->assertNotSame('catalog-listing-videos/live.mp4', $staged);

        $rev = $l->revisions()->first();
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/listing-revisions/{$rev->id}/reject", ['reason' => 'The video shows a phone number.'])->assertOk();
        $this->assertSame('catalog-listing-videos/live.mp4', $l->fresh()->video_path);
        Storage::disk('local')->assertExists('catalog-listing-videos/live.mp4');
        Storage::disk('local')->assertMissing($staged);

        // A live service may drop its video through review; approval removes the file.
        $this->actingAs($owner)->putJson("$base/{$l->id}", ['remove_video' => true])->assertOk();
        $rev = $l->revisions()->where('status', 'pending')->first();
        $this->actingAs($mod)->postJson("/api/v1/admin/marketplace/listing-revisions/{$rev->id}/approve")->assertOk();
        $this->assertNull($l->fresh()->video_path);
        Storage::disk('local')->assertMissing('catalog-listing-videos/live.mp4');
    }
}
