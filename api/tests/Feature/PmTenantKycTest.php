<?php

namespace Tests\Feature;

use App\Models\Lease;
use App\Models\TenantProfile;
use Illuminate\Http\UploadedFile;

class PmTenantKycTest extends ApiTestCase
{
    private function onboardTenantWithKyc($pm, $tenant): TenantProfile
    {
        $listing = $this->makeListing($pm);
        $profile = TenantProfile::create(['user_id' => $tenant->id]);
        Lease::create([
            'tenant_profile_id' => $profile->id,
            'listing_id' => $listing->id,
            'start_date' => now()->subMonth(),
            'rent_amount' => 20000,
            'status' => 'active',
        ]);

        $this->actingAs($tenant)->call('POST', '/api/v1/me/tenant-profile', ['_method' => 'PUT'], [], [
            'kyc_document' => UploadedFile::fake()->image('aadhar.jpg'),
        ])->assertOk();

        return $profile->fresh();
    }

    public function test_pm_sees_kyc_submissions_only_for_their_own_active_tenants(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $strangerPm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);

        $profile = $this->onboardTenantWithKyc($pm, $tenant);

        $this->actingAs($pm)->getJson('/api/v1/pm/tenant-kyc/pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $profile->id)
            ->assertJsonPath('data.0.kyc_status', 'pending');

        $this->actingAs($strangerPm)->getJson('/api/v1/pm/tenant-kyc/pending')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_pm_still_sees_a_tenants_kyc_after_it_has_been_verified(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $profile = $this->onboardTenantWithKyc($pm, $tenant);

        $this->actingAs($pm)
            ->putJson("/api/v1/pm/tenant-kyc/{$profile->id}/review", ['kyc_status' => 'verified'])
            ->assertOk();

        $this->actingAs($pm)->getJson('/api/v1/pm/tenant-kyc/pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.kyc_status', 'verified');
    }

    public function test_pm_can_verify_their_own_tenants_kyc_and_tenant_is_notified(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $profile = $this->onboardTenantWithKyc($pm, $tenant);

        $this->actingAs($pm)
            ->putJson("/api/v1/pm/tenant-kyc/{$profile->id}/review", ['kyc_status' => 'verified'])
            ->assertOk()
            ->assertJsonPath('data.kyc_status', 'verified');

        $this->assertDatabaseHas('notifications', ['user_id' => $tenant->id, 'type' => 'kyc']);
    }

    public function test_a_different_pm_cannot_review_or_view_someone_elses_tenant_kyc(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $strangerPm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $profile = $this->onboardTenantWithKyc($pm, $tenant);

        $this->actingAs($strangerPm)
            ->putJson("/api/v1/pm/tenant-kyc/{$profile->id}/review", ['kyc_status' => 'verified'])
            ->assertForbidden();

        $this->actingAs($strangerPm)
            ->getJson("/api/v1/pm/tenant-kyc/{$profile->id}/document")
            ->assertForbidden();
    }

    public function test_admin_has_no_review_route_and_cannot_verify_via_the_pm_route(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $admin = $this->makeUser(['super_admin']);
        $tenant = $this->makeUser(['tenant']);
        $profile = $this->onboardTenantWithKyc($pm, $tenant);

        $this->actingAs($admin)
            ->putJson("/api/v1/admin/tenant-kyc/{$profile->id}/review", ['kyc_status' => 'verified'])
            ->assertNotFound();

        $this->actingAs($admin)
            ->putJson("/api/v1/pm/tenant-kyc/{$profile->id}/review", ['kyc_status' => 'verified'])
            ->assertForbidden();

        $this->actingAs($admin)
            ->getJson('/api/v1/admin/tenant-kyc/pending')
            ->assertOk();
    }
}
