<?php

namespace Tests\Feature;

use App\Models\ListingReport;

/** "Report this ad" on property listings and the admin triage queue. */
class ListingReportTest extends ApiTestCase
{
    public function test_a_signed_in_visitor_can_report_an_approved_listing_once_while_it_is_open(): void
    {
        $listing = $this->makeListing($this->makeUser(['property_manager']), ['status' => 'approved']);
        $visitor = $this->makeUser(['tenant']);

        $this->actingAs($visitor)->postJson("/api/v1/listings/{$listing->id}/report", ['reason_code' => 'scam'])
            ->assertCreated()->assertJsonPath('data.status', 'open');
        $this->actingAs($visitor)->postJson("/api/v1/listings/{$listing->id}/report", ['reason_code' => 'spam'])
            ->assertStatus(409);
        $this->assertSame(1, ListingReport::count());
    }

    public function test_guests_owners_hidden_listings_and_bad_input_are_refused(): void
    {
        $owner = $this->makeUser(['property_manager']);
        $listing = $this->makeListing($owner, ['status' => 'approved']);
        $pending = $this->makeListing($owner, ['status' => 'pending']);
        $visitor = $this->makeUser(['tenant']);

        $this->postJson("/api/v1/listings/{$listing->id}/report", ['reason_code' => 'scam'])->assertUnauthorized();
        $this->actingAs($owner)->postJson("/api/v1/listings/{$listing->id}/report", ['reason_code' => 'scam'])->assertForbidden();
        $this->actingAs($visitor)->postJson("/api/v1/listings/{$pending->id}/report", ['reason_code' => 'scam'])->assertNotFound();
        $this->actingAs($visitor)->postJson("/api/v1/listings/{$listing->id}/report", ['reason_code' => 'nonsense'])->assertUnprocessable();
        $this->actingAs($visitor)->postJson("/api/v1/listings/{$listing->id}/report", ['reason_code' => 'other'])->assertUnprocessable();
        $this->assertSame(0, ListingReport::count());
    }

    public function test_admins_triage_reports_and_a_handled_report_allows_a_fresh_one(): void
    {
        $listing = $this->makeListing($this->makeUser(['property_manager']), ['status' => 'approved']);
        $visitor = $this->makeUser(['tenant']);
        $admin = $this->makeUser(['moderator']);
        $id = $this->actingAs($visitor)->postJson("/api/v1/listings/{$listing->id}/report", ['reason_code' => 'wrong_info'])->json('data.id');

        $this->actingAs($visitor)->getJson('/api/v1/admin/listing-reports')->assertForbidden();
        $this->actingAs($admin)->getJson('/api/v1/admin/listing-reports')->assertOk()
            ->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.listing.id', $listing->id);
        $this->actingAs($admin)->postJson("/api/v1/admin/listing-reports/$id", ['outcome' => 'dismissed'])->assertOk();
        $this->actingAs($admin)->postJson("/api/v1/admin/listing-reports/$id", ['outcome' => 'resolved'])->assertStatus(409);
        $this->actingAs($admin)->getJson('/api/v1/admin/listing-reports')->assertOk()->assertJsonCount(0, 'data');

        $this->actingAs($visitor)->postJson("/api/v1/listings/{$listing->id}/report", ['reason_code' => 'scam'])->assertCreated();
    }
}
