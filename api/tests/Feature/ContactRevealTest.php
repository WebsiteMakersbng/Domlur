<?php

namespace Tests\Feature;

/**
 * Contact reveal is the one thing this app meters — browsing and full
 * listing detail stay free, unlike the legacy app's hard login wall.
 */
class ContactRevealTest extends ApiTestCase
{
    public function test_free_quota_then_blocked_then_re_reveal_is_free(): void
    {
        $owner = $this->makeUser(['property_manager'], ['phone' => '9800001111']);
        $tenant = $this->makeUser(['tenant']);
        $allowed = config('flatxhub.quota.free_contact_reveals');

        $listings = collect(range(1, $allowed + 1))
            ->map(fn () => $this->makeListing($owner));

        foreach ($listings->take($allowed) as $i => $listing) {
            $this->actingAs($tenant)
                ->postJson("/api/v1/listings/{$listing->id}/reveal-contact")
                ->assertOk()
                ->assertJsonPath('data.quota.used', $i + 1)
                ->assertJsonPath('data.contact.phone', '9800001111');
        }

        // One past the quota must be blocked.
        $this->actingAs($tenant)
            ->postJson('/api/v1/listings/'.$listings->last()->id.'/reveal-contact')
            ->assertStatus(402)
            ->assertJsonPath('error.code', 'quota_exceeded');

        // Re-revealing an already-unlocked listing must never cost another credit.
        $first = $listings->first();
        $this->actingAs($tenant)
            ->postJson("/api/v1/listings/{$first->id}/reveal-contact")
            ->assertOk()
            ->assertJsonPath('data.quota.used', $allowed);
    }

    public function test_reveal_requires_authentication(): void
    {
        $owner = $this->makeUser(['property_manager']);
        $listing = $this->makeListing($owner);

        $this->postJson("/api/v1/listings/{$listing->id}/reveal-contact")
            ->assertStatus(401);
    }
}
