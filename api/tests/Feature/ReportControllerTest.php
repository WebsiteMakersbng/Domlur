<?php

namespace Tests\Feature;

use App\Models\Lease;
use App\Models\Review;
use App\Models\TenantProfile;

class ReportControllerTest extends ApiTestCase
{
    public function test_pm_occupancy_report_only_counts_their_own_listings(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $otherPm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);

        $ownListing = $this->makeListing($pm);
        $this->makeListing($pm); // second listing, no lease -> vacant
        $otherListing = $this->makeListing($otherPm);

        $tenantProfile = TenantProfile::create(['user_id' => $tenant->id]);
        Lease::create([
            'tenant_profile_id' => $tenantProfile->id,
            'listing_id' => $ownListing->id,
            'start_date' => now()->subMonth(),
            'rent_amount' => 20000,
            'status' => 'active',
        ]);
        Lease::create([
            'tenant_profile_id' => $tenantProfile->id,
            'listing_id' => $otherListing->id,
            'start_date' => now()->subMonth(),
            'rent_amount' => 20000,
            'status' => 'active',
        ]);

        $response = $this->actingAs($pm)->getJson('/api/v1/pm/reports/occupancy');

        $response->assertOk()
            ->assertJsonPath('data.total_listings', 2)
            ->assertJsonPath('data.active_leases', 1);
        $this->assertEquals(50.0, $response->json('data.occupancy_rate'));
    }

    public function test_pm_property_performance_report_scopes_to_own_listings(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $stranger = $this->makeUser(['property_manager']);
        $this->makeListing($pm, ['title' => 'Mine']);
        $this->makeListing($stranger, ['title' => 'Not mine']);

        $response = $this->actingAs($pm)->getJson('/api/v1/pm/reports/property-performance');

        $response->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Mine');
    }

    public function test_admin_pm_performance_report_reflects_active_listings_and_ratings(): void
    {
        $admin = $this->makeUser(['super_admin']);
        $pm = $this->makeUser(['property_manager']);
        $reviewer = $this->makeUser(['user']);
        $this->makeListing($pm, ['status' => 'approved']);
        $this->makeListing($pm, ['status' => 'pending']);

        Review::create([
            'review_type' => Review::TYPE_PROPERTY_MANAGER,
            'reviewee_user_id' => $pm->id,
            'author_id' => $reviewer->id,
            'overall_rating' => 4,
            'status' => 'approved',
        ]);

        $response = $this->actingAs($admin)->getJson('/api/v1/admin/reports/pm-performance');

        $response->assertOk();
        $row = collect($response->json('data'))->firstWhere('id', $pm->id);
        $this->assertSame(1, $row['active_listings_count']);
        $this->assertEquals(4.0, $row['average_rating']);
    }

    public function test_non_admin_cannot_access_admin_reports(): void
    {
        $pm = $this->makeUser(['property_manager']);

        $this->actingAs($pm)->getJson('/api/v1/admin/reports/user-growth')->assertStatus(403);
        $this->actingAs($pm)->getJson('/api/v1/admin/reports/pm-performance')->assertStatus(403);
    }
}
