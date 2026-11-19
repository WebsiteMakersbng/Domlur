<?php

namespace Tests\Feature;

class FavoriteTest extends ApiTestCase
{
    public function test_add_list_and_remove_a_favorite(): void
    {
        $owner = $this->makeUser(['property_manager']);
        $tenant = $this->makeUser(['tenant']);
        $listing = $this->makeListing($owner);

        $this->actingAs($tenant)
            ->postJson("/api/v1/favorites/{$listing->id}")
            ->assertOk()
            ->assertJsonPath('data.is_favorite', true);

        $this->actingAs($tenant)
            ->getJson('/api/v1/favorites')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $listing->id);

        $this->actingAs($tenant)
            ->deleteJson("/api/v1/favorites/{$listing->id}")
            ->assertOk()
            ->assertJsonPath('data.is_favorite', false);

        $this->actingAs($tenant)
            ->getJson('/api/v1/favorites')
            ->assertJsonCount(0, 'data');
    }
}
