<?php

namespace Tests\Feature;

use App\Models\CatalogCategory;
use App\Models\CatalogListing;
use App\Models\City;
use App\Models\Locality;
use App\Models\MarketplaceReport;
use App\Models\Vendor;
use App\Models\VendorEntitlement;
use Database\Seeders\MarketplaceCategorySeeder;

/** Slice 6 — "Report this listing" and the Marketplace Reports staff queue. */
class MarketplaceReportTest extends ApiTestCase
{
    private Locality $domlur;

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.enabled' => true]);
        $this->seed(MarketplaceCategorySeeder::class);
        $city = City::firstOrCreate(['slug' => 'bengaluru'], ['name' => 'Bengaluru', 'is_active' => true]);
        $this->domlur = Locality::firstOrCreate(['city_id' => $city->id, 'slug' => 'domlur'], ['name' => 'Domlur']);
    }

    private function listing(array $over = [], bool $paid = true, string $vendorStatus = 'verified'): CatalogListing
    {
        static $n = 0;
        $n++;
        $owner = $this->makeUser(['user']);
        $v = Vendor::create([
            'name' => "Biz $n", 'slug' => "biz-report-$n-".uniqid(), 'category_id' => CatalogCategory::where('slug', 'pg-rentals')->value('id'),
            'city_id' => $this->domlur->city_id, 'locality_id' => $this->domlur->id, 'description' => 'A business', 'status' => $vendorStatus,
        ]);
        $v->members()->attach($owner->id, ['role' => 'owner']);
        $v->contact()->create(['phone' => '9811122233', 'email' => 'private@biz.example', 'consent_at' => now()]);
        if ($paid) {
            VendorEntitlement::create(['vendor_id' => $v->id, 'status' => 'active', 'source' => 'test', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(29), 'listing_limit' => 5, 'banner_limit' => 1]);
        }

        return CatalogListing::create($over + [
            'vendor_id' => $v->id, 'category_id' => $v->category_id, 'city_id' => $v->city_id, 'locality_id' => $v->locality_id,
            'title' => "Reported listing $n", 'slug' => "reported-listing-$n-".uniqid(), 'summary' => 'S', 'attributes' => ['sharing' => 'Single'],
            'status' => 'published', 'published_at' => now()->subDay(),
        ]);
    }

    private function report($user, CatalogListing $l, array $body = ['reason_code' => 'spam'])
    {
        return $this->actingAs($user)->postJson("/api/v1/marketplace/listings/{$l->slug}/report", $body);
    }

    // ---- reporting ---------------------------------------------------------

    public function test_flag_off_everything_is_404(): void
    {
        $l = $this->listing();
        config(['marketplace.enabled' => false]);
        $this->report($this->makeUser(['user']), $l)->assertNotFound();
        $this->actingAs($this->makeUser(['support']))->getJson('/api/v1/admin/marketplace/reports')->assertNotFound();
    }

    public function test_signed_out_visitor_cannot_report(): void
    {
        $l = $this->listing();
        $this->postJson("/api/v1/marketplace/listings/{$l->slug}/report", ['reason_code' => 'spam'])->assertUnauthorized();
        $this->assertSame(0, MarketplaceReport::count());
    }

    public function test_signed_in_customer_can_report_and_it_is_audited_without_free_text(): void
    {
        $l = $this->listing();
        $u = $this->makeUser(['user']);
        $this->report($u, $l, ['reason_code' => 'scam', 'details' => 'Call me on 9000000000'])->assertCreated()->assertJsonPath('data.status', 'open');

        $this->assertDatabaseHas('marketplace_reports', ['listing_id' => $l->id, 'reporter_id' => $u->id, 'reason_code' => 'scam', 'status' => 'open']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'marketplace.report_created', 'user_id' => $u->id]);
        $this->assertStringNotContainsString('9000000000', json_encode(\App\Models\AuditLog::where('action', 'marketplace.report_created')->value('metadata')));
    }

    public function test_validation_unknown_reason_other_needs_details_and_length_cap(): void
    {
        $l = $this->listing();
        $u = $this->makeUser(['user']);
        $this->report($u, $l, ['reason_code' => 'nonsense'])->assertStatus(422);
        $this->report($u, $l, [])->assertStatus(422);
        $this->report($u, $l, ['reason_code' => 'other'])->assertStatus(422);
        $this->report($u, $l, ['reason_code' => 'spam', 'details' => str_repeat('x', 1001)])->assertStatus(422);
        $this->assertSame(0, MarketplaceReport::count());
    }

    public function test_only_publicly_visible_listings_can_be_reported(): void
    {
        $u = $this->makeUser(['user']);
        $this->report($u, $this->listing(['status' => 'draft']))->assertNotFound();
        $this->report($u, $this->listing(['status' => 'pending']))->assertNotFound();
        $this->report($u, $this->listing([], paid: false))->assertNotFound();
        $this->report($u, $this->listing([], vendorStatus: 'suspended'))->assertNotFound();
        $this->actingAs($u)->postJson('/api/v1/marketplace/listings/no-such-listing/report', ['reason_code' => 'spam'])->assertNotFound();
        $this->assertSame(0, MarketplaceReport::count());
    }

    public function test_one_open_report_per_person_per_listing_but_others_and_other_listings_are_fine(): void
    {
        $l = $this->listing();
        $a = $this->makeUser(['user']);
        $b = $this->makeUser(['user']);
        $this->report($a, $l)->assertCreated();
        $this->report($a, $l)->assertStatus(409)->assertJsonPath('error.code', 'already_reported');
        $this->report($b, $l)->assertCreated();
        $this->report($a, $this->listing())->assertCreated();
        $this->assertSame(3, MarketplaceReport::count());
    }

    public function test_a_vendor_member_cannot_report_their_own_business(): void
    {
        $l = $this->listing();
        $owner = $l->vendor->members()->first();
        $this->report($owner, $l)->assertForbidden()->assertJsonPath('error.code', 'own_listing');
    }

    public function test_reasons_endpoint_lists_codes(): void
    {
        $codes = collect($this->getJson('/api/v1/marketplace/report-reasons')->assertOk()->json('data'))->pluck('code');
        $this->assertTrue($codes->contains('spam') && $codes->contains('other'));
    }

    // ---- staff queue -------------------------------------------------------

    public function test_only_reports_handle_staff_can_see_the_queue(): void
    {
        $this->report($this->makeUser(['user']), $this->listing())->assertCreated();
        foreach (['user', 'moderator', 'billing'] as $role) {
            $this->actingAs($this->makeUser([$role]))->getJson('/api/v1/admin/marketplace/reports')->assertForbidden();
        }
        $this->actingAs($this->makeUser(['support']))->getJson('/api/v1/admin/marketplace/reports')->assertOk();
        $this->actingAs($this->makeUser(['super_admin']))->getJson('/api/v1/admin/marketplace/reports')->assertOk();
    }

    public function test_signed_out_cannot_see_the_queue(): void
    {
        $this->getJson('/api/v1/admin/marketplace/reports')->assertUnauthorized();
    }

    public function test_queue_is_oldest_first_open_only_by_default_and_never_leaks_contact_or_reporter_pii(): void
    {
        $l = $this->listing();
        $first = $this->makeUser(['user'], ['name' => 'First Person', 'email' => 'first@secret.example', 'phone' => '9800000001']);
        $second = $this->makeUser(['user'], ['name' => 'Second Person']);
        $this->report($first, $l, ['reason_code' => 'spam'])->assertCreated();
        MarketplaceReport::query()->update(['created_at' => now()->subHours(5)]);
        $this->report($second, $l, ['reason_code' => 'wrong_info', 'details' => 'Price differs'])->assertCreated();

        $res = $this->actingAs($this->makeUser(['support']))->getJson('/api/v1/admin/marketplace/reports')->assertOk();
        $rows = $res->json('data');
        $this->assertCount(2, $rows);
        $this->assertSame('First Person', $rows[0]['reporter']['name']);
        $this->assertSame(2, $rows[0]['listing']['open_reports']);
        $body = $res->getContent();
        foreach (['9811122233', 'private@biz.example', 'first@secret.example', '9800000001'] as $secret) {
            $this->assertStringNotContainsString($secret, $body);
        }
    }

    public function test_resolve_and_dismiss_need_a_note_and_record_who_and_when(): void
    {
        $l = $this->listing();
        $r1 = MarketplaceReport::find($this->report($this->makeUser(['user']), $l)->json('data.id'));
        $r2 = MarketplaceReport::find($this->report($this->makeUser(['user']), $l)->json('data.id'));
        $staff = $this->makeUser(['support']);

        $this->actingAs($staff)->postJson("/api/v1/admin/marketplace/reports/{$r1->id}/resolve", [])->assertStatus(422);
        $this->actingAs($staff)->postJson("/api/v1/admin/marketplace/reports/{$r1->id}/resolve", ['reason' => 'abc'])->assertStatus(422);
        $this->actingAs($staff)->postJson("/api/v1/admin/marketplace/reports/{$r1->id}/resolve", ['reason' => 'Vendor corrected the price'])->assertOk()->assertJsonPath('data.status', 'resolved');
        $this->actingAs($staff)->postJson("/api/v1/admin/marketplace/reports/{$r2->id}/dismiss", ['reason' => 'No issue found'])->assertOk()->assertJsonPath('data.status', 'dismissed');

        $this->assertDatabaseHas('marketplace_reports', ['id' => $r1->id, 'status' => 'resolved', 'handled_by' => $staff->id, 'open_key' => null]);
        $this->assertNotNull($r1->fresh()->handled_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'marketplace.report_resolved', 'user_id' => $staff->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'marketplace.report_dismissed', 'user_id' => $staff->id]);

        // Handled reports leave the default (open) queue but stay visible under their status.
        $this->actingAs($staff)->getJson('/api/v1/admin/marketplace/reports')->assertJsonCount(0, 'data');
        $this->actingAs($staff)->getJson('/api/v1/admin/marketplace/reports?status=resolved')->assertJsonCount(1, 'data');
        $this->actingAs($staff)->getJson('/api/v1/admin/marketplace/reports?status=all')->assertJsonCount(2, 'data');
        $this->actingAs($staff)->getJson('/api/v1/admin/marketplace/reports?status=bogus')->assertStatus(422);
    }

    public function test_a_handled_report_cannot_be_handled_twice_and_a_new_report_is_allowed_afterwards(): void
    {
        $l = $this->listing();
        $u = $this->makeUser(['user']);
        $id = $this->report($u, $l)->json('data.id');
        $staff = $this->makeUser(['support']);
        $this->actingAs($staff)->postJson("/api/v1/admin/marketplace/reports/$id/resolve", ['reason' => 'Handled it'])->assertOk();
        $this->actingAs($staff)->postJson("/api/v1/admin/marketplace/reports/$id/dismiss", ['reason' => 'Second try'])->assertStatus(409);
        $this->assertSame('resolved', MarketplaceReport::find($id)->status);

        $this->report($u, $l)->assertCreated(); // the earlier one is closed, so a fresh report is accepted
    }

    public function test_handling_a_report_never_changes_the_listing(): void
    {
        $l = $this->listing();
        $id = $this->report($this->makeUser(['user']), $l)->json('data.id');
        $this->actingAs($this->makeUser(['support']))->postJson("/api/v1/admin/marketplace/reports/$id/resolve", ['reason' => 'Looked into it'])->assertOk();
        $this->assertSame('published', $l->fresh()->status);
        // support cannot take it down either: that is content.stop
        $this->actingAs($this->makeUser(['support']))->postJson("/api/v1/admin/marketplace/listings/{$l->id}/stop", ['reason' => 'Not allowed'])->assertForbidden();
    }
}
