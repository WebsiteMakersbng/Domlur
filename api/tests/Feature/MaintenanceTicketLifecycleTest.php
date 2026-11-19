<?php

namespace Tests\Feature;

use App\Models\Lease;
use App\Models\MaintenanceTicket;
use App\Models\TechnicianProfile;
use App\Models\TenantProfile;

class MaintenanceTicketLifecycleTest extends ApiTestCase
{
    private function ticketWithAssignedTechnician($pm, $tenant, $technician): MaintenanceTicket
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
        TechnicianProfile::create(['user_id' => $technician->id, 'created_by' => $pm->id, 'status' => 'active']);

        return MaintenanceTicket::create([
            'tenant_profile_id' => $profile->id,
            'listing_id' => $listing->id,
            'category' => 'plumbing',
            'description' => 'Leaking tap',
            'urgency' => 'medium',
            'status' => 'assigned',
            'assigned_to' => $technician->id,
        ]);
    }

    public function test_technician_marking_a_ticket_completed_auto_closes_it(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $technician = $this->makeUser(['technician']);
        $ticket = $this->ticketWithAssignedTechnician($pm, $tenant, $technician);

        $this->actingAs($technician)
            ->putJson("/api/v1/maintenance-tickets/{$ticket->id}", ['status' => 'completed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'closed');

        $this->assertSame('closed', $ticket->fresh()->status);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $tenant->id,
            'type' => 'maintenance',
            'message' => 'Your plumbing ticket is now closed.',
        ]);
    }

    public function test_technician_can_still_set_intermediate_statuses_without_auto_closing(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $technician = $this->makeUser(['technician']);
        $ticket = $this->ticketWithAssignedTechnician($pm, $tenant, $technician);

        $this->actingAs($technician)
            ->putJson("/api/v1/maintenance-tickets/{$ticket->id}", ['status' => 'in_progress'])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress');

        $this->actingAs($technician)
            ->putJson("/api/v1/maintenance-tickets/{$ticket->id}", ['status' => 'waiting_parts'])
            ->assertOk()
            ->assertJsonPath('data.status', 'waiting_parts');

        $this->assertSame('waiting_parts', $ticket->fresh()->status);
    }

    public function test_a_different_technician_cannot_complete_someone_elses_assigned_ticket(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $technician = $this->makeUser(['technician']);
        $otherTechnician = $this->makeUser(['technician']);
        $ticket = $this->ticketWithAssignedTechnician($pm, $tenant, $technician);

        $this->actingAs($otherTechnician)
            ->putJson("/api/v1/maintenance-tickets/{$ticket->id}", ['status' => 'completed'])
            ->assertForbidden();

        $this->assertSame('assigned', $ticket->fresh()->status);
    }

    public function test_pm_cannot_set_completed_directly_only_the_technician_drives_progress(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $technician = $this->makeUser(['technician']);
        $ticket = $this->ticketWithAssignedTechnician($pm, $tenant, $technician);

        $this->actingAs($pm)
            ->putJson("/api/v1/maintenance-tickets/{$ticket->id}", ['status' => 'completed'])
            ->assertForbidden();
    }

    public function test_pm_can_still_manually_close_a_ticket_that_is_already_completed(): void
    {
        // Covers a ticket that reached "completed" through some path other than
        // the technician's own auto-close conversion (e.g. seeded/legacy data) —
        // the owner's manual close capability stays available, unchanged.
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $technician = $this->makeUser(['technician']);
        $ticket = $this->ticketWithAssignedTechnician($pm, $tenant, $technician);
        $ticket->update(['status' => 'completed']);

        $this->actingAs($pm)
            ->putJson("/api/v1/maintenance-tickets/{$ticket->id}", ['status' => 'closed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'closed');
    }
}
