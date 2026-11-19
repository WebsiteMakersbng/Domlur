<?php

namespace Tests\Feature;

use App\Models\Lease;
use App\Models\TenantProfile;

class DepositManagementTest extends ApiTestCase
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
            'deposit_amount' => 40000,
            'status' => 'active',
        ]);
    }

    public function test_deposit_starts_held_and_pm_can_record_a_deduction(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $lease = $this->makeLease($pm, $tenant);

        $this->assertSame('held', $lease->fresh()->deposit_status);

        $response = $this->actingAs($pm)->postJson("/api/v1/leases/{$lease->id}/deposit/deduction", [
            'reason' => 'Wall damage',
            'amount' => 5000,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.deposit_status', 'partially_deducted')
            ->assertJsonPath('data.deposit_deductions.0.reason', 'Wall damage')
            ->assertJsonPath('data.deposit_deductions.0.amount', 5000);
    }

    public function test_deductions_accumulate_and_refund_is_terminal(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $lease = $this->makeLease($pm, $tenant);

        $this->actingAs($pm)->postJson("/api/v1/leases/{$lease->id}/deposit/deduction", ['reason' => 'Cleaning', 'amount' => 1000])->assertOk();
        $this->actingAs($pm)->postJson("/api/v1/leases/{$lease->id}/deposit/deduction", ['reason' => 'Repaint', 'amount' => 2000])->assertOk();

        $this->assertCount(2, $lease->fresh()->deposit_deductions);

        $this->actingAs($pm)->postJson("/api/v1/leases/{$lease->id}/deposit/refund")
            ->assertOk()
            ->assertJsonPath('data.deposit_status', 'refunded');

        $this->actingAs($pm)->postJson("/api/v1/leases/{$lease->id}/deposit/deduction", ['reason' => 'Too late', 'amount' => 500])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'deposit_already_refunded');
    }

    public function test_a_different_pm_cannot_manage_the_deposit(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $strangerPm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $lease = $this->makeLease($pm, $tenant);

        $this->actingAs($strangerPm)
            ->postJson("/api/v1/leases/{$lease->id}/deposit/deduction", ['reason' => 'x', 'amount' => 100])
            ->assertForbidden();

        $this->actingAs($strangerPm)
            ->postJson("/api/v1/leases/{$lease->id}/deposit/refund")
            ->assertForbidden();
    }

    public function test_tenant_can_read_their_own_deposit_status_but_not_modify_it(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $lease = $this->makeLease($pm, $tenant);

        $this->actingAs($pm)->postJson("/api/v1/leases/{$lease->id}/deposit/deduction", ['reason' => 'Damage', 'amount' => 3000]);

        $this->actingAs($tenant)->getJson('/api/v1/me/leases')
            ->assertOk()
            ->assertJsonPath('data.0.deposit_status', 'partially_deducted')
            ->assertJsonPath('data.0.deposit_deductions.0.reason', 'Damage');

        $this->actingAs($tenant)
            ->postJson("/api/v1/leases/{$lease->id}/deposit/refund")
            ->assertForbidden();
    }
}
