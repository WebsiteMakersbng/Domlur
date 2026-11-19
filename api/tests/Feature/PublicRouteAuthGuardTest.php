<?php

namespace Tests\Feature;

use App\Models\Lead;

/**
 * A real gap in test coverage let a serious bug through: routes that must stay
 * public (no auth:sanctum middleware) still want to *optionally* recognize a
 * logged-in viewer via $request->user(). But the app's default guard is 'web'
 * (session-based), not 'sanctum' — so a bare $request->user() on an unguarded
 * route silently returns null even with a perfectly valid Bearer token, no
 * matter who's asking. `actingAs()` in tests sets the user on every guard
 * directly, which is exactly why this was invisible to the existing suite —
 * it never round-trips a real token through an HTTP header. These tests do.
 */
class PublicRouteAuthGuardTest extends ApiTestCase
{
    private function tokenFor($user): string
    {
        return $user->createToken('test')->plainTextToken;
    }

    public function test_listing_show_recognizes_a_real_bearer_token_for_is_favorite(): void
    {
        $owner = $this->makeUser(['property_manager']);
        $viewer = $this->makeUser(['tenant']);
        $listing = $this->makeListing($owner);
        $viewer->favorites()->attach($listing->id);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($viewer))
            ->getJson("/api/v1/listings/{$listing->id}");

        $response->assertOk()->assertJsonPath('data.listing.is_favorite', true);
    }

    public function test_listing_index_recognizes_a_real_bearer_token_for_is_favorite(): void
    {
        $owner = $this->makeUser(['property_manager']);
        $viewer = $this->makeUser(['tenant']);
        $listing = $this->makeListing($owner);
        $viewer->favorites()->attach($listing->id);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($viewer))
            ->getJson('/api/v1/listings');

        $row = collect($response->json('data'))->firstWhere('id', $listing->id);
        $this->assertNotNull($row);
        $this->assertTrue($row['is_favorite']);
    }

    public function test_listing_show_treats_a_missing_or_invalid_token_as_a_guest_not_an_error(): void
    {
        $owner = $this->makeUser(['property_manager']);
        $listing = $this->makeListing($owner);

        $this->getJson("/api/v1/listings/{$listing->id}")
            ->assertOk()
            ->assertJsonPath('data.listing.is_favorite', false);

        $this->withHeader('Authorization', 'Bearer not-a-real-token')
            ->getJson("/api/v1/listings/{$listing->id}")
            ->assertOk()
            ->assertJsonPath('data.listing.is_favorite', false);
    }

    public function test_lead_submitted_by_a_real_logged_in_user_over_bearer_token_is_linked_and_shows_in_mine(): void
    {
        $owner = $this->makeUser(['property_manager']);
        $submitter = $this->makeUser(['tenant']);
        $listing = $this->makeListing($owner);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($submitter))
            ->postJson('/api/v1/leads', [
                'listing_id' => $listing->id,
                'name' => $submitter->name,
                'phone' => $submitter->phone,
                'message' => 'Interested',
            ]);

        $response->assertCreated();
        $leadId = $response->json('data.id');

        $this->assertDatabaseHas('leads', ['id' => $leadId, 'user_id' => $submitter->id]);

        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($submitter))
            ->getJson('/api/v1/leads/mine')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $leadId);
    }

    public function test_a_guest_can_still_submit_a_lead_with_no_token(): void
    {
        $owner = $this->makeUser(['property_manager']);
        $listing = $this->makeListing($owner);

        $response = $this->postJson('/api/v1/leads', [
            'listing_id' => $listing->id,
            'name' => 'Guest Person',
            'phone' => '9998887777',
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('leads', ['id' => $response->json('data.id'), 'user_id' => null]);
    }

    public function test_a_guest_without_a_phone_number_is_rejected(): void
    {
        $owner = $this->makeUser(['property_manager']);
        $listing = $this->makeListing($owner);

        $this->postJson('/api/v1/leads', ['listing_id' => $listing->id, 'name' => 'Guest Person'])
            ->assertStatus(422);
    }

    /** The PM follows up in-app via messaging, not a phone call — so a logged-in submitter
     *  shouldn't be blocked just because their account has no phone number on file. */
    public function test_a_logged_in_user_with_no_phone_on_file_can_still_submit_a_lead(): void
    {
        $owner = $this->makeUser(['property_manager']);
        $submitter = $this->makeUser(['tenant'], ['phone' => null]);
        $listing = $this->makeListing($owner);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($submitter))
            ->postJson('/api/v1/leads', ['listing_id' => $listing->id, 'message' => 'Interested']);

        $response->assertCreated();
        $this->assertDatabaseHas('leads', [
            'id' => $response->json('data.id'),
            'user_id' => $submitter->id,
            'name' => $submitter->name,
            'phone' => null,
        ]);
    }
}
