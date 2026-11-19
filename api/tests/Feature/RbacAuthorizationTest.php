<?php

namespace Tests\Feature;

use App\Models\Lease;
use App\Models\Locality;
use App\Models\PmApplication;
use App\Models\PropertyApplication;
use App\Models\Role;
use App\Models\TechnicianProfile;
use App\Models\TenantProfile;

/**
 * The RBAC + domain-model refactor opened several new authorization
 * surfaces at once. These pin down the highest-risk ones so a future change
 * can't silently reopen the gap the property_manager role was meant to close.
 */
class RbacAuthorizationTest extends ApiTestCase
{
    private function localityId(): int
    {
        $owner = $this->makeUser(['property_manager']);
        $this->makeListing($owner); // ensures a city/locality row exists

        return Locality::first()->id;
    }

    public function test_listing_creation_requires_property_manager_or_admin(): void
    {
        $localityId = $this->localityId();
        $payload = ['type' => 'flat', 'locality_id' => $localityId, 'rent' => 15000];

        $plainUser = $this->makeUser(['user']);
        $this->actingAs($plainUser)
            ->postJson('/api/v1/listings', $payload)
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'forbidden');

        $pm = $this->makeUser(['property_manager']);
        $this->actingAs($pm)
            ->postJson('/api/v1/listings', $payload)
            ->assertStatus(201);

        $admin = $this->makeUser(['super_admin']);
        $this->actingAs($admin)
            ->postJson('/api/v1/listings', $payload)
            ->assertStatus(201);
    }

    public function test_pm_application_approval_attaches_role_and_unblocks_listing_creation(): void
    {
        $localityId = $this->localityId();
        $payload = ['type' => 'flat', 'locality_id' => $localityId, 'rent' => 12000];

        $applicant = $this->makeUser(['user']);
        $pmApplication = PmApplication::create([
            'user_id' => $applicant->id,
            'business_name' => 'Test Realty',
            'status' => 'pending',
        ]);

        $this->actingAs($applicant)
            ->postJson('/api/v1/listings', $payload)
            ->assertStatus(403);

        $admin = $this->makeUser(['super_admin']);
        $this->actingAs($admin)
            ->putJson("/api/v1/admin/pm-applications/{$pmApplication->id}/review", ['status' => 'approved'])
            ->assertOk();

        $this->assertTrue($applicant->fresh()->hasRole(Role::PROPERTY_MANAGER));

        $this->actingAs($applicant->fresh())
            ->postJson('/api/v1/listings', $payload)
            ->assertStatus(201);
    }

    public function test_technician_status_change_is_restricted_to_the_creating_pm(): void
    {
        $creatingPm = $this->makeUser(['property_manager']);
        $strangerPm = $this->makeUser(['property_manager']);
        $technicianUser = $this->makeUser(['technician']);

        $profile = TechnicianProfile::create([
            'user_id' => $technicianUser->id,
            'created_by' => $creatingPm->id,
            'status' => 'active',
        ]);

        $this->actingAs($strangerPm)
            ->putJson("/api/v1/technicians/{$profile->id}/status", ['status' => 'disabled'])
            ->assertStatus(403);

        $this->actingAs($creatingPm)
            ->putJson("/api/v1/technicians/{$profile->id}/status", ['status' => 'disabled'])
            ->assertOk();

        $this->assertSame('disabled', $profile->fresh()->status);
    }

    public function test_property_application_transitions_are_pm_or_admin_only_and_withdrawn_is_terminal(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $applicant = $this->makeUser(['tenant']);
        $listing = $this->makeListing($pm);

        $application = PropertyApplication::create([
            'user_id' => $applicant->id,
            'listing_id' => $listing->id,
            'status' => 'applied',
        ]);

        // The applicant themself cannot move the pipeline forward.
        $this->actingAs($applicant)
            ->putJson("/api/v1/property-applications/{$application->id}/status", ['status' => 'under_review'])
            ->assertStatus(403);

        // The owning PM can.
        $this->actingAs($pm)
            ->putJson("/api/v1/property-applications/{$application->id}/status", ['status' => 'under_review'])
            ->assertOk();

        // The applicant withdraws — a terminal state.
        $this->actingAs($applicant)
            ->postJson("/api/v1/property-applications/{$application->id}/withdraw")
            ->assertOk();

        $this->actingAs($pm)
            ->putJson("/api/v1/property-applications/{$application->id}/status", ['status' => 'shortlisted'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'invalid_transition');
    }

    public function test_rent_payments_are_lease_owner_scoped_with_no_duplicate_period(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $strangerPm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $listing = $this->makeListing($pm);
        $tenantProfile = TenantProfile::create(['user_id' => $tenant->id]);

        $lease = Lease::create([
            'tenant_profile_id' => $tenantProfile->id,
            'listing_id' => $listing->id,
            'start_date' => now()->subMonth(),
            'rent_amount' => 20000,
        ]);

        $this->actingAs($strangerPm)
            ->postJson("/api/v1/leases/{$lease->id}/rent-payments", [
                'amount' => 20000,
                'period_month' => now()->startOfMonth()->toDateString(),
            ])
            ->assertStatus(403);

        $this->actingAs($pm)
            ->postJson("/api/v1/leases/{$lease->id}/rent-payments", [
                'amount' => 20000,
                'period_month' => now()->startOfMonth()->toDateString(),
            ])
            ->assertStatus(201);

        // Posting the same period again updates the existing row, not a duplicate.
        $this->actingAs($pm)
            ->postJson("/api/v1/leases/{$lease->id}/rent-payments", [
                'amount' => 21000,
                'period_month' => now()->startOfMonth()->toDateString(),
                'status' => 'paid',
            ])
            ->assertStatus(201);

        $this->assertDatabaseCount('rent_payments', 1);
        $this->assertDatabaseHas('rent_payments', ['lease_id' => $lease->id, 'amount' => 21000, 'status' => 'paid']);
    }

    public function test_a_pm_cannot_apply_to_rent_or_request_a_visit_on_any_listing(): void
    {
        $owningPm = $this->makeUser(['property_manager']);
        $otherPm = $this->makeUser(['property_manager']);
        $listing = $this->makeListing($owningPm);

        // Blocked on their own listing...
        $this->actingAs($owningPm)
            ->postJson('/api/v1/property-applications', ['listing_id' => $listing->id])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'pm_cannot_apply');

        $this->actingAs($owningPm)
            ->postJson('/api/v1/visit-requests', ['listing_id' => $listing->id])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'pm_cannot_apply');

        // ...and equally blocked on someone else's listing — PMs never apply/visit as a tenant would.
        $this->actingAs($otherPm)
            ->postJson('/api/v1/property-applications', ['listing_id' => $listing->id])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'pm_cannot_apply');

        $this->actingAs($otherPm)
            ->postJson('/api/v1/visit-requests', ['listing_id' => $listing->id])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'pm_cannot_apply');

        $this->assertDatabaseCount('property_applications', 0);
        $this->assertDatabaseCount('visit_requests', 0);
    }

    public function test_privilege_escalation_on_roles_endpoint_is_blocked_for_non_super_admins(): void
    {
        $moderator = $this->makeUser(['moderator']);
        $target = $this->makeUser(['tenant']);

        $this->actingAs($moderator)
            ->putJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['super_admin']])
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'forbidden');

        $this->assertFalse($target->fresh()->hasRole(Role::SUPER_ADMIN));

        // A moderator can still change non-elevated roles.
        $this->actingAs($moderator)
            ->putJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['property_manager']])
            ->assertOk();

        // Only a super admin may grant an elevated role.
        $superAdmin = $this->makeUser(['super_admin']);
        $this->actingAs($superAdmin)
            ->putJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => ['super_admin']])
            ->assertOk();

        $this->assertTrue($target->fresh()->hasRole(Role::SUPER_ADMIN));
    }
}
