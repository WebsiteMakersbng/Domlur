<?php

namespace Tests\Feature;

use App\Models\Lease;
use App\Models\RentPayment;
use App\Models\TenantProfile;
use Illuminate\Support\Facades\Artisan;

class RentDueDateTest extends ApiTestCase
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

    public function test_recording_a_rent_payment_defaults_the_due_date_to_the_5th(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $lease = $this->makeLease($pm, $tenant);

        $response = $this->actingAs($pm)->postJson("/api/v1/leases/{$lease->id}/rent-payments", [
            'amount' => 20000,
            'period_month' => '2026-09-01',
        ]);

        $response->assertCreated()->assertJsonPath('data.due_date', '2026-09-05');
    }

    public function test_a_pm_can_set_an_explicit_due_date(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $lease = $this->makeLease($pm, $tenant);

        $response = $this->actingAs($pm)->postJson("/api/v1/leases/{$lease->id}/rent-payments", [
            'amount' => 20000,
            'period_month' => '2026-09-01',
            'due_date' => '2026-09-10',
        ]);

        $response->assertCreated()->assertJsonPath('data.due_date', '2026-09-10');
    }

    public function test_mark_overdue_command_flips_only_past_due_unpaid_payments(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $lease = $this->makeLease($pm, $tenant);

        $pastDue = RentPayment::create([
            'lease_id' => $lease->id, 'amount' => 20000, 'period_month' => now()->subMonth()->startOfMonth(),
            'due_date' => now()->subDays(3), 'status' => 'due',
        ]);
        $notYetDue = RentPayment::create([
            'lease_id' => $lease->id, 'amount' => 20000, 'period_month' => now()->startOfMonth(),
            'due_date' => now()->addDays(3), 'status' => 'due',
        ]);
        $alreadyPaid = RentPayment::create([
            'lease_id' => $lease->id, 'amount' => 20000, 'period_month' => now()->subMonths(2)->startOfMonth(),
            'due_date' => now()->subDays(30), 'status' => 'paid', 'paid_at' => now()->subDays(29),
        ]);

        Artisan::call('rent:mark-overdue');

        $this->assertSame('overdue', $pastDue->fresh()->status);
        $this->assertSame('due', $notYetDue->fresh()->status);
        $this->assertSame('paid', $alreadyPaid->fresh()->status);
    }
}
