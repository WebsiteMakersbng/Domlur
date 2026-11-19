<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Lease;
use App\Models\PropertyApplication;
use App\Models\TenantProfile;

/**
 * The Notification Center UI and API worked from day one, but nothing ever
 * created a real Notification row in response to an actual event — only
 * seeded ones existed. These pin down that the dispatcher is actually wired
 * into the controllers, not just that the service class compiles.
 */
class NotificationDispatchTest extends ApiTestCase
{
    public function test_property_application_status_change_notifies_the_applicant(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $applicant = $this->makeUser(['tenant']);
        $listing = $this->makeListing($pm);
        $application = PropertyApplication::create(['user_id' => $applicant->id, 'listing_id' => $listing->id, 'status' => 'applied']);

        $this->actingAs($pm)
            ->putJson("/api/v1/property-applications/{$application->id}/status", ['status' => 'under_review'])
            ->assertOk();

        $this->assertDatabaseHas('notifications', ['user_id' => $applicant->id, 'type' => 'application_status']);
    }

    public function test_lease_renewal_request_notifies_the_pm(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $listing = $this->makeListing($pm);
        $profile = TenantProfile::create(['user_id' => $tenant->id]);
        $lease = Lease::create([
            'tenant_profile_id' => $profile->id,
            'listing_id' => $listing->id,
            'start_date' => now()->subMonth(),
            'rent_amount' => 20000,
        ]);

        $this->actingAs($tenant)
            ->postJson("/api/v1/leases/{$lease->id}/renewal-request")
            ->assertOk();

        $this->assertDatabaseHas('notifications', ['user_id' => $pm->id, 'type' => 'lease']);
    }

    public function test_announcement_notifies_only_tenants_with_an_active_lease_on_the_scoped_listing(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $inScopeTenant = $this->makeUser(['tenant']);
        $otherTenant = $this->makeUser(['tenant']);
        $listing = $this->makeListing($pm);
        $otherListing = $this->makeListing($pm, ['slug' => 'other-listing']);

        $inScopeProfile = TenantProfile::create(['user_id' => $inScopeTenant->id]);
        Lease::create(['tenant_profile_id' => $inScopeProfile->id, 'listing_id' => $listing->id, 'start_date' => now()->subMonth(), 'rent_amount' => 20000]);

        $otherProfile = TenantProfile::create(['user_id' => $otherTenant->id]);
        Lease::create(['tenant_profile_id' => $otherProfile->id, 'listing_id' => $otherListing->id, 'start_date' => now()->subMonth(), 'rent_amount' => 20000]);

        $this->actingAs($pm)
            ->postJson('/api/v1/announcements', ['listing_id' => $listing->id, 'title' => 'Notice', 'body' => 'Test'])
            ->assertStatus(201);

        $this->assertDatabaseHas('notifications', ['user_id' => $inScopeTenant->id, 'type' => 'announcement']);
        $this->assertDatabaseMissing('notifications', ['user_id' => $otherTenant->id, 'type' => 'announcement']);
    }

    public function test_a_user_can_opt_out_of_a_notification_type(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $applicant = $this->makeUser(['tenant'], ['notification_preferences' => ['application_status' => false]]);
        $listing = $this->makeListing($pm);
        $application = PropertyApplication::create(['user_id' => $applicant->id, 'listing_id' => $listing->id, 'status' => 'applied']);

        $this->actingAs($pm)
            ->putJson("/api/v1/property-applications/{$application->id}/status", ['status' => 'under_review'])
            ->assertOk();

        $this->assertDatabaseMissing('notifications', ['user_id' => $applicant->id, 'type' => 'application_status']);
    }
}
