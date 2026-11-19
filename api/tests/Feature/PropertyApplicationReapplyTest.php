<?php

namespace Tests\Feature;

class PropertyApplicationReapplyTest extends ApiTestCase
{
    public function test_a_tenant_can_reapply_after_withdrawing(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $listing = $this->makeListing($pm);

        $first = $this->actingAs($tenant)->postJson('/api/v1/property-applications', ['listing_id' => $listing->id]);
        $first->assertCreated()->assertJsonPath('data.status', 'applied');
        $firstId = $first->json('data.id');

        $this->actingAs($tenant)->postJson("/api/v1/property-applications/{$firstId}/withdraw")->assertOk();

        $second = $this->actingAs($tenant)->postJson('/api/v1/property-applications', ['listing_id' => $listing->id]);
        $second->assertCreated()->assertJsonPath('data.status', 'applied');

        $this->assertNotSame($firstId, $second->json('data.id'));
        $this->assertDatabaseHas('property_applications', ['id' => $firstId, 'status' => 'withdrawn']);
        $this->assertDatabaseHas('property_applications', ['id' => $second->json('data.id'), 'status' => 'applied']);
    }

    public function test_a_tenant_cannot_apply_twice_while_already_active(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $listing = $this->makeListing($pm);

        $first = $this->actingAs($tenant)->postJson('/api/v1/property-applications', ['listing_id' => $listing->id]);
        $first->assertCreated();

        $second = $this->actingAs($tenant)->postJson('/api/v1/property-applications', ['listing_id' => $listing->id]);
        $second->assertOk(); // 200, not 201 — no new row created
        $this->assertSame($first->json('data.id'), $second->json('data.id'));

        $this->assertDatabaseCount('property_applications', 1);
    }

    public function test_a_tenant_can_reapply_after_rejection(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $listing = $this->makeListing($pm);

        $firstId = $this->actingAs($tenant)
            ->postJson('/api/v1/property-applications', ['listing_id' => $listing->id])
            ->json('data.id');

        $this->actingAs($pm)
            ->putJson("/api/v1/property-applications/{$firstId}/status", ['status' => 'rejected'])
            ->assertOk();

        $second = $this->actingAs($tenant)->postJson('/api/v1/property-applications', ['listing_id' => $listing->id]);
        $second->assertCreated();
        $this->assertNotSame($firstId, $second->json('data.id'));
    }
}
