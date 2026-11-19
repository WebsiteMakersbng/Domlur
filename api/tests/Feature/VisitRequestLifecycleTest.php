<?php

namespace Tests\Feature;

class VisitRequestLifecycleTest extends ApiTestCase
{
    public function test_tenant_can_propose_a_preferred_time_and_the_pm_is_notified(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $listing = $this->makeListing($pm);

        $response = $this->actingAs($tenant)->postJson('/api/v1/visit-requests', [
            'listing_id' => $listing->id,
            'preferred_at' => now()->addDays(2)->toIso8601String(),
            'notes' => 'Weekend preferred',
        ]);

        $response->assertCreated();
        $this->assertNotNull($response->json('data.preferred_at'));

        $this->assertDatabaseHas('notifications', ['user_id' => $pm->id, 'type' => 'visit', 'title' => 'Visit requested']);

        // The PM's own visit-requests list must show it (this is the "reflected in the PM
        // portal" behavior — scoped via listing ownership, not by who submitted it).
        $this->actingAs($pm)->getJson('/api/v1/visit-requests')
            ->assertOk()
            ->assertJsonPath('data.0.id', $response->json('data.id'))
            ->assertJsonPath('data.0.preferred_at', $response->json('data.preferred_at'));
    }

    public function test_pm_confirming_a_time_notifies_the_tenant(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $listing = $this->makeListing($pm);

        $visitId = $this->actingAs($tenant)
            ->postJson('/api/v1/visit-requests', ['listing_id' => $listing->id])
            ->json('data.id');

        $this->actingAs($pm)
            ->putJson("/api/v1/visit-requests/{$visitId}/status", [
                'status' => 'scheduled',
                'scheduled_at' => now()->addDay()->toIso8601String(),
            ])
            ->assertOk();

        $this->assertDatabaseHas('notifications', ['user_id' => $tenant->id, 'type' => 'visit', 'title' => 'Visit confirmed']);
    }

    public function test_preferred_at_must_be_in_the_future(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $listing = $this->makeListing($pm);

        $this->actingAs($tenant)->postJson('/api/v1/visit-requests', [
            'listing_id' => $listing->id,
            'preferred_at' => now()->subDay()->toIso8601String(),
        ])->assertStatus(422);
    }
}
