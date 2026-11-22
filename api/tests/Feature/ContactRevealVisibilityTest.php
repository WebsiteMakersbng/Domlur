<?php

namespace Tests\Feature;

use App\Models\ContactReveal;
use App\Models\Listing;

/**
 * Legacy finding (related to #6): POST /api/v1/listings/{listing}/reveal-contact had no visibility check, so any
 * signed-in user could obtain the owner's name and phone for a pending/rejected/expired listing, spending quota.
 * It now applies the same rule as the detail endpoint: approved is open to signed-in callers under the existing
 * quota rules; anything else is 404 for everyone but the owner and staff.
 */
class ContactRevealVisibilityTest extends ApiTestCase
{
    private const HIDDEN = ['pending', 'rejected', 'expired'];

    private function reveal($user, Listing $l)
    {
        return $this->actingAs($user)->postJson("/api/v1/listings/{$l->id}/reveal-contact");
    }

    public function test_denied_reveals_return_404_with_no_contact_and_consume_no_quota(): void
    {
        $owner = $this->makeUser(['property_manager'], ['phone' => '9811122233']);
        $viewer = $this->makeUser(['tenant']);

        foreach (self::HIDDEN as $status) {
            $listing = $this->makeListing($owner, ['status' => $status]);

            $res = $this->reveal($viewer, $listing)->assertNotFound();

            $body = $res->getContent();
            $this->assertStringNotContainsString('9811122233', $body, "$status: phone must not leak");
            $this->assertArrayNotHasKey('contact', (array) $res->json('data'));
            $this->assertSame(0, ContactReveal::where('user_id', $viewer->id)->count(), "$status: no quota row recorded");
        }
    }

    public function test_a_stranger_property_manager_is_denied_too(): void
    {
        $listing = $this->makeListing($this->makeUser(['property_manager']), ['status' => 'pending']);
        $other = $this->makeUser(['property_manager']);

        $this->reveal($other, $listing)->assertNotFound();
        $this->assertSame(0, ContactReveal::where('user_id', $other->id)->count());
    }

    public function test_marketplace_only_staff_roles_are_denied(): void
    {
        $listing = $this->makeListing($this->makeUser(['property_manager']), ['status' => 'pending']);
        foreach (['support', 'billing'] as $role) {
            $u = $this->makeUser([$role]);
            $this->reveal($u, $listing)->assertNotFound();
            $this->assertSame(0, ContactReveal::where('user_id', $u->id)->count());
        }
    }

    public function test_denied_attempts_do_not_eat_the_quota_for_later_approved_reveals(): void
    {
        $owner = $this->makeUser(['property_manager']);
        $viewer = $this->makeUser(['tenant']);
        $allowed = (int) config('flatxhub.quota.free_contact_reveals');

        foreach (range(1, $allowed + 3) as $_) {
            $this->reveal($viewer, $this->makeListing($owner, ['status' => 'pending']))->assertNotFound();
        }

        $this->reveal($viewer, $this->makeListing($owner, ['status' => 'approved']))->assertOk()
            ->assertJsonPath('data.quota.used', 1)->assertJsonPath('data.quota.allowed', $allowed);
    }

    public function test_a_listing_that_stops_being_approved_stops_revealing_even_to_someone_who_unlocked_it_before(): void
    {
        $owner = $this->makeUser(['property_manager'], ['phone' => '9822233344']);
        $viewer = $this->makeUser(['tenant']);
        $listing = $this->makeListing($owner, ['status' => 'approved']);
        $this->reveal($viewer, $listing)->assertOk();

        $listing->update(['status' => 'rejected']);

        $res = $this->reveal($viewer, $listing)->assertNotFound();
        $this->assertStringNotContainsString('9822233344', $res->getContent());
        $this->assertSame(1, ContactReveal::where('user_id', $viewer->id)->count(), 'the earlier unlock row is untouched');
    }

    public function test_the_owner_and_staff_can_still_reach_contact_on_a_non_approved_listing(): void
    {
        $owner = $this->makeUser(['property_manager'], ['phone' => '9833344455']);
        $listing = $this->makeListing($owner, ['status' => 'pending']);

        foreach ([$owner, $this->makeUser(['moderator']), $this->makeUser(['super_admin'])] as $who) {
            $this->reveal($who, $listing)->assertOk()->assertJsonPath('data.contact.phone', '9833344455');
        }
    }

    public function test_approved_listings_keep_the_existing_quota_rules(): void
    {
        $owner = $this->makeUser(['property_manager'], ['phone' => '9844455566']);
        $viewer = $this->makeUser(['tenant']);
        $allowed = (int) config('flatxhub.quota.free_contact_reveals');
        $listings = collect(range(1, $allowed + 1))->map(fn () => $this->makeListing($owner, ['status' => 'approved']));

        foreach ($listings->take($allowed) as $i => $l) {
            $this->reveal($viewer, $l)->assertOk()->assertJsonPath('data.contact.phone', '9844455566')->assertJsonPath('data.quota.used', $i + 1);
        }
        $this->reveal($viewer, $listings->last())->assertStatus(402)->assertJsonPath('error.code', 'quota_exceeded');
        $this->reveal($viewer, $listings->first())->assertOk()->assertJsonPath('data.quota.used', $allowed); // repeat is free
        $this->assertSame($allowed, ContactReveal::where('user_id', $viewer->id)->count());
    }

    public function test_reveal_still_requires_authentication(): void
    {
        $listing = $this->makeListing($this->makeUser(['property_manager']), ['status' => 'approved']);

        $this->postJson("/api/v1/listings/{$listing->id}/reveal-contact")->assertStatus(401);
    }
}
