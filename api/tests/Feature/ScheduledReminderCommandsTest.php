<?php

namespace Tests\Feature;

use App\Models\Lease;
use App\Models\MaintenanceTicket;
use App\Models\RentPayment;
use App\Models\TenantProfile;
use Illuminate\Support\Facades\Artisan;

class ScheduledReminderCommandsTest extends ApiTestCase
{
    public function test_remind_expiring_leases_notifies_tenant_and_pm_within_the_window(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $listing = $this->makeListing($pm);
        $profile = TenantProfile::create(['user_id' => $tenant->id]);

        $expiringSoon = Lease::create([
            'tenant_profile_id' => $profile->id,
            'listing_id' => $listing->id,
            'start_date' => now()->subMonths(11),
            'end_date' => now()->addDays(10),
            'rent_amount' => 20000,
            'status' => 'active',
        ]);

        $farOut = Lease::create([
            'tenant_profile_id' => $profile->id,
            'listing_id' => $listing->id,
            'start_date' => now(),
            'end_date' => now()->addMonths(6),
            'rent_amount' => 20000,
            'status' => 'active',
        ]);

        Artisan::call('leases:remind-expiring', ['--days' => 30]);

        $this->assertDatabaseHas('notifications', ['user_id' => $tenant->id, 'type' => 'lease', 'title' => 'Lease ending soon']);
        $this->assertDatabaseHas('notifications', ['user_id' => $pm->id, 'type' => 'lease', 'title' => 'Tenant lease ending soon']);
        $this->assertDatabaseCount('notifications', 2);
    }

    public function test_remind_due_rent_notifies_tenant_for_due_and_overdue_payments_only(): void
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
            'status' => 'active',
        ]);

        RentPayment::create(['lease_id' => $lease->id, 'amount' => 20000, 'period_month' => now()->subMonth()->startOfMonth(), 'status' => 'overdue']);
        RentPayment::create(['lease_id' => $lease->id, 'amount' => 20000, 'period_month' => now()->startOfMonth(), 'status' => 'due']);
        RentPayment::create(['lease_id' => $lease->id, 'amount' => 20000, 'period_month' => now()->subMonths(2)->startOfMonth(), 'status' => 'paid']);

        Artisan::call('rent:remind-due');

        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseHas('notifications', ['user_id' => $tenant->id, 'type' => 'lease']);
    }

    public function test_escalate_stale_maintenance_tickets_notifies_the_owner_once(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $listing = $this->makeListing($pm);
        $profile = TenantProfile::create(['user_id' => $tenant->id]);

        $stale = MaintenanceTicket::create([
            'tenant_profile_id' => $profile->id,
            'listing_id' => $listing->id,
            'category' => 'plumbing',
            'description' => 'Leak',
            'urgency' => 'high',
            'status' => 'open',
        ]);
        $stale->forceFill(['updated_at' => now()->subHours(72)])->saveQuietly();

        $fresh = MaintenanceTicket::create([
            'tenant_profile_id' => $profile->id,
            'listing_id' => $listing->id,
            'category' => 'electrical',
            'description' => 'Flicker',
            'urgency' => 'low',
            'status' => 'open',
        ]);

        Artisan::call('maintenance:escalate-stale', ['--hours' => 48]);

        $this->assertNotNull($stale->fresh()->escalated_at);
        $this->assertNull($fresh->fresh()->escalated_at);
        $this->assertDatabaseHas('notifications', ['user_id' => $pm->id, 'type' => 'maintenance', 'title' => 'Maintenance ticket stalled']);
        $this->assertDatabaseCount('notifications', 1);

        // Re-running immediately must not double-notify for the same still-stuck ticket.
        Artisan::call('maintenance:escalate-stale', ['--hours' => 48]);
        $this->assertDatabaseCount('notifications', 1);
    }
}
