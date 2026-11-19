<?php

namespace Tests\Feature;

/**
 * The legacy app had zero ownership check on listing writes — anyone could
 * update, delete, or bump any listing. These tests pin down the fix so it
 * can never silently regress.
 */
class ListingAuthorizationTest extends ApiTestCase
{
    public function test_unauthenticated_requests_are_rejected(): void
    {
        $owner = $this->makeUser(['property_manager']);
        $listing = $this->makeListing($owner);

        $this->postJson("/api/v1/listings/{$listing->id}/bump")
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'unauthenticated');

        $this->putJson("/api/v1/listings/{$listing->id}", ['rent' => 1])
            ->assertStatus(401);

        $this->deleteJson("/api/v1/listings/{$listing->id}")
            ->assertStatus(401);
    }

    public function test_a_non_owner_cannot_mutate_someone_elses_listing(): void
    {
        $owner = $this->makeUser(['property_manager']);
        $stranger = $this->makeUser(['property_manager']);
        $listing = $this->makeListing($owner);

        $this->actingAs($stranger)
            ->postJson("/api/v1/listings/{$listing->id}/bump")
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'forbidden');

        $this->actingAs($stranger)
            ->putJson("/api/v1/listings/{$listing->id}", ['rent' => 99999])
            ->assertStatus(403);

        $this->actingAs($stranger)
            ->deleteJson("/api/v1/listings/{$listing->id}")
            ->assertStatus(403);

        $this->assertDatabaseHas('listings', ['id' => $listing->id, 'rent' => 20000]); // unchanged
    }

    public function test_an_admin_can_mutate_any_listing(): void
    {
        $owner = $this->makeUser(['property_manager']);
        $admin = $this->makeUser(['super_admin']);
        $listing = $this->makeListing($owner);

        $this->actingAs($admin)
            ->putJson("/api/v1/listings/{$listing->id}", ['rent' => 25000])
            ->assertOk()
            ->assertJsonPath('data.listing.rent', 25000);

        $this->actingAs($admin)
            ->deleteJson("/api/v1/listings/{$listing->id}")
            ->assertOk();
    }

    public function test_the_owner_can_bump_update_and_delete_their_own_listing(): void
    {
        $owner = $this->makeUser(['property_manager']);
        $listing = $this->makeListing($owner);

        $this->actingAs($owner)
            ->postJson("/api/v1/listings/{$listing->id}/bump")
            ->assertOk();
        $this->assertNotNull($listing->fresh()->bumped_at);

        $this->actingAs($owner)
            ->putJson("/api/v1/listings/{$listing->id}", ['rent' => 21000])
            ->assertOk()
            ->assertJsonPath('data.listing.rent', 21000);

        $this->actingAs($owner)
            ->deleteJson("/api/v1/listings/{$listing->id}")
            ->assertOk();
        $this->assertSoftDeleted('listings', ['id' => $listing->id]);
    }

    public function test_browsing_and_detail_never_require_authentication(): void
    {
        $owner = $this->makeUser(['property_manager']);
        $listing = $this->makeListing($owner);

        $this->getJson('/api/v1/listings')->assertOk();
        $this->getJson("/api/v1/listings/{$listing->id}")->assertOk();
    }

    /**
     * A failed implicit route-model-binding surfaces to Laravel's exception handler as
     * NotFoundHttpException, not ModelNotFoundException — carrying Eloquent's internal
     * message ("No query results for model [...]") unless the handler explicitly
     * overrides it. Pins down that API clients never see that raw message.
     */
    public function test_bumping_or_deleting_an_already_deleted_listing_returns_a_friendly_404(): void
    {
        $owner = $this->makeUser(['property_manager']);
        $listing = $this->makeListing($owner);
        $listing->delete();

        $response = $this->actingAs($owner)->postJson("/api/v1/listings/{$listing->id}/bump");

        $response->assertStatus(404)->assertJsonPath('error.message', 'That resource no longer exists.');
        $this->assertStringNotContainsString('No query results', $response->json('error.message'));
    }
}
