<?php

namespace Tests\Feature;

use App\Models\Lease;
use App\Models\PropertyApplication;

/**
 * Pins down the fix for a real structural bug: approving a PropertyApplication used to be a
 * dead end (no Lease, no TenantProfile, no role) — the applicant could never actually become a
 * real tenant on their own account. These prove the whole chain now works end to end.
 */
class PropertyApplicationOnboardingTest extends ApiTestCase
{
    private function shortlist(PropertyApplication $application, $pm): PropertyApplication
    {
        $this->actingAs($pm)->putJson("/api/v1/property-applications/{$application->id}/status", ['status' => 'under_review'])->assertOk();
        $this->actingAs($pm)->putJson("/api/v1/property-applications/{$application->id}/status", ['status' => 'shortlisted'])->assertOk();

        return $application->fresh();
    }

    public function test_approving_an_application_creates_a_real_lease_and_attaches_the_tenant_role(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $applicant = $this->makeUser(['user']);
        $listing = $this->makeListing($pm, ['rent' => 18000, 'deposit' => 54000]);

        $application = PropertyApplication::create(['user_id' => $applicant->id, 'listing_id' => $listing->id, 'status' => 'applied']);
        $this->shortlist($application, $pm);

        $response = $this->actingAs($pm)->putJson("/api/v1/property-applications/{$application->id}/status", ['status' => 'approved']);

        $response->assertOk()->assertJsonPath('data.status', 'approved');
        $leaseId = $response->json('data.lease_id');
        $this->assertNotNull($leaseId);

        $this->assertDatabaseHas('leases', [
            'id' => $leaseId,
            'listing_id' => $listing->id,
            'rent_amount' => 18000,
            'deposit_amount' => 54000,
            'status' => 'active',
        ]);

        $applicant->refresh();
        $this->assertTrue($applicant->hasRole('tenant'));
        $this->assertNotNull($applicant->tenantProfile);
    }

    public function test_approving_one_application_auto_rejects_siblings_on_the_same_listing_only(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $winner = $this->makeUser(['user']);
        $loser = $this->makeUser(['user']);
        $unrelatedApplicant = $this->makeUser(['user']);
        $listing = $this->makeListing($pm);
        $otherListing = $this->makeListing($pm, ['slug' => 'other-listing']);

        $winnerApp = $this->shortlist(
            PropertyApplication::create(['user_id' => $winner->id, 'listing_id' => $listing->id, 'status' => 'applied']),
            $pm
        );
        $loserApp = PropertyApplication::create(['user_id' => $loser->id, 'listing_id' => $listing->id, 'status' => 'applied']);
        $unrelatedApp = PropertyApplication::create(['user_id' => $unrelatedApplicant->id, 'listing_id' => $otherListing->id, 'status' => 'applied']);

        $this->actingAs($pm)->putJson("/api/v1/property-applications/{$winnerApp->id}/status", ['status' => 'approved'])->assertOk();

        $this->assertSame('rejected', $loserApp->fresh()->status);
        $this->assertSame('applied', $unrelatedApp->fresh()->status); // different listing — untouched
        $this->assertDatabaseHas('notifications', ['user_id' => $loser->id, 'type' => 'application_status']);
    }

    public function test_a_newly_onboarded_applicant_can_immediately_raise_a_maintenance_ticket(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $applicant = $this->makeUser(['user']);
        $listing = $this->makeListing($pm);

        $application = $this->shortlist(
            PropertyApplication::create(['user_id' => $applicant->id, 'listing_id' => $listing->id, 'status' => 'applied']),
            $pm
        );
        $this->actingAs($pm)->putJson("/api/v1/property-applications/{$application->id}/status", ['status' => 'approved'])->assertOk();

        $response = $this->actingAs($applicant)->postJson('/api/v1/maintenance-tickets', [
            'category' => 'plumbing',
            'description' => 'Leaking tap',
        ]);

        $response->assertCreated();
    }

    public function test_a_non_owning_pm_still_cannot_approve(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $strangerPm = $this->makeUser(['property_manager']);
        $applicant = $this->makeUser(['user']);
        $listing = $this->makeListing($pm);

        $application = $this->shortlist(
            PropertyApplication::create(['user_id' => $applicant->id, 'listing_id' => $listing->id, 'status' => 'applied']),
            $pm
        );

        $this->actingAs($strangerPm)
            ->putJson("/api/v1/property-applications/{$application->id}/status", ['status' => 'approved'])
            ->assertForbidden();

        $this->assertSame('shortlisted', $application->fresh()->status);
    }
}
