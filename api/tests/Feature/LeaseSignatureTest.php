<?php

namespace Tests\Feature;

use App\Models\Lease;
use App\Models\TenantProfile;

class LeaseSignatureTest extends ApiTestCase
{
    private function makeLease($pm, $tenant): Lease
    {
        $listing = $this->makeListing($pm);
        $profile = TenantProfile::create(['user_id' => $tenant->id]);

        return Lease::create([
            'tenant_profile_id' => $profile->id,
            'listing_id' => $listing->id,
            'start_date' => now()->subMonth(),
            'rent_amount' => 20000,
            'status' => 'active',
        ]);
    }

    public function test_pm_and_tenant_can_each_sign_independently(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $lease = $this->makeLease($pm, $tenant);

        $this->actingAs($tenant)
            ->postJson("/api/v1/leases/{$lease->id}/sign", ['signed_name' => 'Tenant Name', 'agree' => true])
            ->assertCreated()
            ->assertJsonPath('data.tenant_signed', true)
            ->assertJsonPath('data.pm_signed', false);

        $this->actingAs($pm)
            ->postJson("/api/v1/leases/{$lease->id}/sign", ['signed_name' => 'PM Name', 'agree' => true])
            ->assertCreated()
            ->assertJsonPath('data.tenant_signed', true)
            ->assertJsonPath('data.pm_signed', true);

        $this->assertDatabaseHas('lease_signatures', ['lease_id' => $lease->id, 'user_id' => $tenant->id, 'signed_name' => 'Tenant Name']);
        $this->assertDatabaseHas('lease_signatures', ['lease_id' => $lease->id, 'user_id' => $pm->id, 'signed_name' => 'PM Name']);
    }

    public function test_cannot_sign_the_same_lease_twice(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $lease = $this->makeLease($pm, $tenant);

        $this->actingAs($tenant)->postJson("/api/v1/leases/{$lease->id}/sign", ['signed_name' => 'Tenant Name', 'agree' => true])->assertCreated();

        $this->actingAs($tenant)
            ->postJson("/api/v1/leases/{$lease->id}/sign", ['signed_name' => 'Tenant Name', 'agree' => true])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'already_signed');
    }

    public function test_agree_checkbox_and_name_are_required(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $lease = $this->makeLease($pm, $tenant);

        $this->actingAs($tenant)
            ->postJson("/api/v1/leases/{$lease->id}/sign", ['signed_name' => 'Tenant Name'])
            ->assertStatus(422);

        $this->actingAs($tenant)
            ->postJson("/api/v1/leases/{$lease->id}/sign", ['agree' => true])
            ->assertStatus(422);
    }

    public function test_a_stranger_cannot_sign_someone_elses_lease(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $stranger = $this->makeUser(['tenant']);
        $lease = $this->makeLease($pm, $tenant);

        $this->actingAs($stranger)
            ->postJson("/api/v1/leases/{$lease->id}/sign", ['signed_name' => 'Stranger', 'agree' => true])
            ->assertForbidden();
    }

    public function test_signing_does_not_gate_any_other_lease_action(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $lease = $this->makeLease($pm, $tenant);

        // Unsigned lease — every other action still works exactly as before.
        $this->actingAs($pm)
            ->putJson("/api/v1/leases/{$lease->id}/checklist", ['move_in_checklist' => ['keys_handed_over' => true]])
            ->assertOk();

        $this->actingAs($tenant)->getJson('/api/v1/me/leases')->assertOk()->assertJsonPath('data.0.pm_signed', false);
    }
}
