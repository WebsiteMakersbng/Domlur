<?php

namespace Tests\Feature;

use App\Models\Listing;

/**
 * Legacy finding #6: GET /api/v1/listings/{listing} was public and had no status check, so a pending or rejected
 * listing could be read by anyone who guessed its id (and each read bumped its view counter).
 *
 * Approved listings stay public. Everything else is visible only to its owner and to staff (moderation, owner preview).
 */
class ListingVisibilityTest extends ApiTestCase
{
    private const HIDDEN = ['pending', 'rejected', 'expired'];

    public function test_anyone_can_read_an_approved_listing_without_signing_in(): void
    {
        $listing = $this->makeListing($this->makeUser(['property_manager']), ['status' => 'approved']);

        $this->getJson("/api/v1/listings/{$listing->id}")->assertOk()->assertJsonPath('data.listing.id', $listing->id);
    }

    public function test_every_non_approved_status_is_404_for_the_public_and_does_not_count_a_view(): void
    {
        $owner = $this->makeUser(['property_manager']);
        foreach (self::HIDDEN as $status) {
            $listing = $this->makeListing($owner, ['status' => $status, 'views' => 0]);

            $this->getJson("/api/v1/listings/{$listing->id}")->assertNotFound();
            $this->assertSame(0, (int) Listing::find($listing->id)->views, "$status: a refused read must not bump views");
        }
    }

    public function test_a_signed_in_stranger_and_a_tenant_get_404_too_not_403(): void
    {
        $listing = $this->makeListing($this->makeUser(['property_manager']), ['status' => 'pending']);

        foreach ([$this->makeUser(['tenant']), $this->makeUser(['property_manager'])] as $stranger) {
            $this->actingAs($stranger)->getJson("/api/v1/listings/{$listing->id}")->assertNotFound();
        }
    }

    public function test_the_owner_can_preview_their_own_listing_in_any_status(): void
    {
        $owner = $this->makeUser(['property_manager']);
        foreach (self::HIDDEN as $status) {
            $listing = $this->makeListing($owner, ['status' => $status]);

            $this->actingAs($owner)->getJson("/api/v1/listings/{$listing->id}")->assertOk()->assertJsonPath('data.listing.id', $listing->id);
        }
    }

    public function test_staff_can_open_any_listing_for_moderation(): void
    {
        $listing = $this->makeListing($this->makeUser(['property_manager']), ['status' => 'pending']);

        foreach (['moderator', 'super_admin'] as $role) {
            $this->actingAs($this->makeUser([$role]))->getJson("/api/v1/listings/{$listing->id}")->assertOk()->assertJsonPath('data.listing.id', $listing->id);
        }
    }

    public function test_marketplace_only_staff_roles_do_not_gain_access_to_unapproved_property_listings(): void
    {
        $listing = $this->makeListing($this->makeUser(['property_manager']), ['status' => 'pending']);

        foreach (['support', 'billing'] as $role) {
            $this->actingAs($this->makeUser([$role]))->getJson("/api/v1/listings/{$listing->id}")->assertNotFound();
        }
    }

    public function test_the_similar_listings_list_still_only_contains_approved_listings(): void
    {
        $owner = $this->makeUser(['property_manager']);
        $main = $this->makeListing($owner, ['status' => 'approved']);
        $this->makeListing($owner, ['status' => 'pending', 'title' => 'Hidden pending']);
        $ok = $this->makeListing($owner, ['status' => 'approved', 'title' => 'Visible approved']);

        $ids = collect($this->getJson("/api/v1/listings/{$main->id}")->assertOk()->json('data.similar'))->pluck('id')->all();

        $this->assertSame([$ok->id], $ids);
    }

    public function test_the_public_list_still_hides_non_approved_listings(): void
    {
        $owner = $this->makeUser(['property_manager']);
        $this->makeListing($owner, ['status' => 'pending', 'title' => 'Hidden pending']);
        $this->makeListing($owner, ['status' => 'approved', 'title' => 'Visible approved']);

        $titles = collect($this->getJson('/api/v1/listings')->assertOk()->json('data'))->pluck('title')->all();

        $this->assertContains('Visible approved', $titles);
        $this->assertNotContains('Hidden pending', $titles);
    }

    public function test_the_old_unauthenticated_test_route_is_gone_in_every_environment(): void
    {
        foreach (['local', 'testing', 'production'] as $env) {
            $this->app['env'] = $env;
            $this->postJson('/api/test_multipart', ['secret' => 'x'])->assertNotFound();
            $this->post('/api/test_multipart', ['a' => 'b'])->assertNotFound();
        }
        $this->assertFalse(collect(app('router')->getRoutes()->getRoutes())->contains(fn ($r) => str_contains($r->uri(), 'test_multipart')));
    }
}
