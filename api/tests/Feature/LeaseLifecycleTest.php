<?php

namespace Tests\Feature;

use App\Models\Lease;
use App\Models\TenantProfile;

class LeaseLifecycleTest extends ApiTestCase
{
    private function makeLease($pm, $tenant, array $attrs = []): Lease
    {
        $listing = $this->makeListing($pm);
        $tenantProfile = TenantProfile::create(['user_id' => $tenant->id]);

        return Lease::create(array_merge([
            'tenant_profile_id' => $tenantProfile->id,
            'listing_id' => $listing->id,
            'start_date' => now()->subMonth(),
            'rent_amount' => 20000,
            'status' => 'active',
        ], $attrs));
    }

    public function test_pm_can_renew_a_lease_with_a_pending_renewal_request(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $lease = $this->makeLease($pm, $tenant, ['renewal_requested_at' => now()]);

        $response = $this->actingAs($pm)->postJson("/api/v1/leases/{$lease->id}/renew");

        $response->assertOk();
        $this->assertSame('expired', $lease->fresh()->status);
        $this->assertDatabaseHas('leases', [
            'tenant_profile_id' => $lease->tenant_profile_id,
            'listing_id' => $lease->listing_id,
            'status' => 'active',
        ]);
    }

    public function test_a_different_pm_cannot_renew_or_update_the_checklist(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $strangerPm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $lease = $this->makeLease($pm, $tenant, ['renewal_requested_at' => now()]);

        $this->actingAs($strangerPm)->postJson("/api/v1/leases/{$lease->id}/renew")->assertForbidden();
        $this->actingAs($strangerPm)
            ->putJson("/api/v1/leases/{$lease->id}/checklist", ['move_in_checklist' => ['keys_handed_over' => true]])
            ->assertForbidden();
    }

    public function test_pm_can_renew_proactively_without_a_tenant_request_and_revise_rent(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $lease = $this->makeLease($pm, $tenant);

        $response = $this->actingAs($pm)->postJson("/api/v1/leases/{$lease->id}/renew", ['rent_amount' => 22000]);

        $response->assertOk()->assertJsonPath('data.rent_amount', 22000);
    }

    public function test_renewing_a_non_active_lease_is_rejected(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $lease = $this->makeLease($pm, $tenant, ['status' => 'terminated']);

        $this->actingAs($pm)->postJson("/api/v1/leases/{$lease->id}/renew")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'lease_not_active');
    }

    public function test_pm_can_update_the_checklist_and_tenant_can_read_it(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $lease = $this->makeLease($pm, $tenant);

        $this->actingAs($pm)
            ->putJson("/api/v1/leases/{$lease->id}/checklist", ['move_in_checklist' => ['keys_handed_over' => true]])
            ->assertOk()
            ->assertJsonPath('data.move_in_checklist.keys_handed_over', true);

        $this->actingAs($tenant)->getJson('/api/v1/me/leases')
            ->assertOk()
            ->assertJsonPath('data.0.move_in_checklist.keys_handed_over', true);
    }
}
