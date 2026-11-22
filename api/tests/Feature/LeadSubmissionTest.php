<?php

namespace Tests\Feature;

use App\Models\Lead;

/**
 * Hardening of the public enquiry endpoint (issue #8): guests and signed-in users can still
 * enquire on approved listings, while the endpoint is throttled, validates phone/message, and
 * refuses listings that aren't publicly visible. Lead data stays readable only by the listing
 * owner, staff, and the submitter.
 */
class LeadSubmissionTest extends ApiTestCase
{
    private function bearer($user): array
    {
        // The sanctum guard memoises the resolved user for the life of the app instance, so a
        // test that switches callers has to reset it or every request would run as the first one.
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$user->createToken('t')->plainTextToken];
    }

    // ---- compatible submissions -------------------------------------------------------

    public function test_guest_can_enquire_on_an_approved_listing(): void
    {
        $listing = $this->makeListing($this->makeUser(['property_manager']));

        $this->postJson('/api/v1/leads', ['listing_id' => $listing->id, 'name' => 'Guest', 'phone' => '9998887777', 'message' => 'Is it available?'])
            ->assertCreated();

        $this->assertDatabaseHas('leads', ['listing_id' => $listing->id, 'name' => 'Guest', 'phone' => '9998887777', 'user_id' => null]);
    }

    public function test_signed_in_user_can_enquire_without_name_or_phone(): void
    {
        $submitter = $this->makeUser(['tenant']);
        $listing = $this->makeListing($this->makeUser(['property_manager']));

        $this->withHeaders($this->bearer($submitter))
            ->postJson('/api/v1/leads', ['listing_id' => $listing->id])
            ->assertCreated();

        $this->assertDatabaseHas('leads', ['listing_id' => $listing->id, 'user_id' => $submitter->id, 'name' => $submitter->name, 'phone' => $submitter->phone]);
    }

    /** What the shipped web and mobile clients actually send: empty strings or nulls for blanks. */
    public function test_payload_shapes_sent_by_existing_web_and_mobile_clients_still_work(): void
    {
        $listing = $this->makeListing($this->makeUser(['property_manager']));

        // web: empty message string; mobile: explicit nulls and source
        $this->postJson('/api/v1/leads', ['listing_id' => $listing->id, 'name' => 'Web', 'phone' => '9998887777', 'message' => ''])->assertCreated();
        $this->postJson('/api/v1/leads', [
            'listing_id' => $listing->id, 'name' => 'Mobile', 'phone' => '+91 99988 87777',
            'message' => null, 'preferred_move_date' => null, 'occupancy' => null, 'source' => 'interest',
        ])->assertCreated();
    }

    /** @dataProvider acceptablePhones */
    public function test_common_phone_formats_are_accepted(string $phone): void
    {
        $listing = $this->makeListing($this->makeUser(['property_manager']));

        $this->postJson('/api/v1/leads', ['listing_id' => $listing->id, 'name' => 'G', 'phone' => $phone])->assertCreated();
    }

    public static function acceptablePhones(): array
    {
        return [['9998887777'], ['+919998887777'], ['+91 99988 87777'], ['099988 87777'], ['(080) 4123-4567']];
    }

    public function test_message_at_the_limit_is_accepted(): void
    {
        $listing = $this->makeListing($this->makeUser(['property_manager']));

        $this->postJson('/api/v1/leads', ['listing_id' => $listing->id, 'name' => 'G', 'phone' => '9998887777', 'message' => str_repeat('x', 2000)])->assertCreated();
    }

    // ---- invalid input ----------------------------------------------------------------

    /** @dataProvider badPhones */
    public function test_invalid_phone_numbers_are_rejected_and_nothing_is_stored(string $phone): void
    {
        $listing = $this->makeListing($this->makeUser(['property_manager']));

        $this->postJson('/api/v1/leads', ['listing_id' => $listing->id, 'name' => 'G', 'phone' => $phone])
            ->assertStatus(422)
            ->assertJsonValidationErrorFor('phone', 'error.fields');

        $this->assertSame(0, Lead::count());
    }

    public static function badPhones(): array
    {
        return [['not a phone'], ['12345'], ['<b>9998887777</b>'], ['1234567890123456'], ['99988 87777 ext 5'], ['      ']];
    }

    public function test_the_custom_phone_rule_reports_a_friendly_message(): void
    {
        $listing = $this->makeListing($this->makeUser(['property_manager']));

        $this->postJson('/api/v1/leads', ['listing_id' => $listing->id, 'name' => 'G', 'phone' => 'not a phone'])
            ->assertStatus(422)
            ->assertJsonPath('error.fields.phone.0', 'Enter a valid phone number.');
    }

    public function test_signed_in_user_with_an_invalid_phone_is_also_rejected(): void
    {
        $submitter = $this->makeUser(['tenant']);
        $listing = $this->makeListing($this->makeUser(['property_manager']));

        $this->withHeaders($this->bearer($submitter))
            ->postJson('/api/v1/leads', ['listing_id' => $listing->id, 'phone' => 'call me maybe'])
            ->assertStatus(422);
    }

    public function test_oversized_message_is_rejected(): void
    {
        $listing = $this->makeListing($this->makeUser(['property_manager']));

        $this->postJson('/api/v1/leads', ['listing_id' => $listing->id, 'name' => 'G', 'phone' => '9998887777', 'message' => str_repeat('x', 2001)])
            ->assertStatus(422)
            ->assertJsonValidationErrorFor('message', 'error.fields');

        $this->assertSame(0, Lead::count());
    }

    public function test_missing_fields_and_bad_source_are_rejected(): void
    {
        $listing = $this->makeListing($this->makeUser(['property_manager']));

        $this->postJson('/api/v1/leads', [])->assertStatus(422);
        $this->postJson('/api/v1/leads', ['listing_id' => $listing->id, 'name' => 'G', 'phone' => '9998887777', 'source' => 'spam'])->assertStatus(422);
    }

    // ---- non-public listings ----------------------------------------------------------

    /** @dataProvider nonPublicStatuses */
    public function test_enquiries_on_non_public_listings_are_rejected_and_not_stored(string $status): void
    {
        $owner = $this->makeUser(['property_manager']);
        $listing = $this->makeListing($owner, ['status' => $status]);

        $this->postJson('/api/v1/leads', ['listing_id' => $listing->id, 'name' => 'G', 'phone' => '9998887777'])
            ->assertStatus(422)
            ->assertJsonValidationErrorFor('listing_id', 'error.fields');

        // Not even the listing's own owner or a staff member can enquire on a non-public listing.
        $this->withHeaders($this->bearer($owner))->postJson('/api/v1/leads', ['listing_id' => $listing->id])->assertStatus(422);
        $this->withHeaders($this->bearer($this->makeUser(['super_admin'])))->postJson('/api/v1/leads', ['listing_id' => $listing->id])->assertStatus(422);

        $this->assertSame(0, Lead::count());
    }

    public static function nonPublicStatuses(): array
    {
        return [['pending'], ['rejected'], ['expired']];
    }

    /** A pending listing and a nonexistent one must be indistinguishable to a caller. */
    public function test_a_non_public_listing_gives_the_same_response_as_a_missing_one(): void
    {
        $pending = $this->makeListing($this->makeUser(['property_manager']), ['status' => 'pending']);
        $payload = ['name' => 'G', 'phone' => '9998887777'];

        $a = $this->postJson('/api/v1/leads', $payload + ['listing_id' => $pending->id]);
        $b = $this->postJson('/api/v1/leads', $payload + ['listing_id' => 999999]);

        $this->assertSame($a->status(), $b->status());
        $this->assertSame($a->json('error.fields'), $b->json('error.fields'));
    }

    // ---- rate limiting ----------------------------------------------------------------

    public function test_guest_submissions_are_rate_limited_per_minute(): void
    {
        $listing = $this->makeListing($this->makeUser(['property_manager']));
        $payload = ['listing_id' => $listing->id, 'name' => 'G', 'phone' => '9998887777'];
        $limit = config('flatxhub.leads.throttle_per_minute');

        for ($i = 0; $i < $limit; $i++) {
            $this->postJson('/api/v1/leads', $payload)->assertCreated();
        }
        $this->postJson('/api/v1/leads', $payload)->assertStatus(429);

        $this->assertSame($limit, Lead::count());
    }

    public function test_the_limit_is_per_caller_so_one_noisy_user_does_not_block_others(): void
    {
        $listing = $this->makeListing($this->makeUser(['property_manager']));
        $noisy = $this->makeUser(['tenant']);
        $other = $this->makeUser(['tenant']);
        $limit = config('flatxhub.leads.throttle_per_minute');

        for ($i = 0; $i < $limit; $i++) {
            $this->withHeaders($this->bearer($noisy))->postJson('/api/v1/leads', ['listing_id' => $listing->id])->assertCreated();
        }
        $this->withHeaders($this->bearer($noisy))->postJson('/api/v1/leads', ['listing_id' => $listing->id])->assertStatus(429);
        $this->withHeaders($this->bearer($other))->postJson('/api/v1/leads', ['listing_id' => $listing->id])->assertCreated();
    }

    public function test_rejected_submissions_also_count_toward_the_limit(): void
    {
        $limit = config('flatxhub.leads.throttle_per_minute');

        for ($i = 0; $i < $limit; $i++) {
            $this->postJson('/api/v1/leads', [])->assertStatus(422);
        }
        $this->postJson('/api/v1/leads', [])->assertStatus(429);
    }

    public function test_the_hourly_cap_applies_even_when_the_minute_window_is_clear(): void
    {
        $listing = $this->makeListing($this->makeUser(['property_manager']));
        config(['flatxhub.leads.throttle_per_minute' => 1000, 'flatxhub.leads.throttle_per_hour' => 3]);

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/v1/leads', ['listing_id' => $listing->id, 'name' => 'G', 'phone' => '9998887777'])->assertCreated();
        }
        $this->postJson('/api/v1/leads', ['listing_id' => $listing->id, 'name' => 'G', 'phone' => '9998887777'])->assertStatus(429);
    }

    // ---- lead data stays scoped -------------------------------------------------------

    public function test_lead_data_is_still_visible_only_to_the_owner_staff_and_the_submitter(): void
    {
        $owner = $this->makeUser(['property_manager']);
        $stranger = $this->makeUser(['property_manager']);
        $submitter = $this->makeUser(['tenant']);
        $listing = $this->makeListing($owner);

        $this->withHeaders($this->bearer($submitter))->postJson('/api/v1/leads', ['listing_id' => $listing->id, 'message' => 'Hi'])->assertCreated();

        $this->withHeaders($this->bearer($owner))->getJson('/api/v1/leads')->assertOk()->assertJsonCount(1, 'data');
        $this->withHeaders($this->bearer($this->makeUser(['super_admin'])))->getJson('/api/v1/leads')->assertOk()->assertJsonCount(1, 'data');
        $this->withHeaders($this->bearer($submitter))->getJson('/api/v1/leads/mine')->assertOk()->assertJsonCount(1, 'data');
        $this->withHeaders($this->bearer($stranger))->getJson('/api/v1/leads')->assertOk()->assertJsonCount(0, 'data');
        $this->withHeaders($this->bearer($stranger))->getJson('/api/v1/leads/mine')->assertOk()->assertJsonCount(0, 'data');
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/leads')->assertStatus(401);
        $this->getJson('/api/v1/leads/mine')->assertStatus(401);
    }

    public function test_the_submit_response_does_not_echo_personal_data(): void
    {
        $listing = $this->makeListing($this->makeUser(['property_manager']));

        $response = $this->postJson('/api/v1/leads', ['listing_id' => $listing->id, 'name' => 'Guest', 'phone' => '9998887777'])->assertCreated();

        $this->assertStringNotContainsString('9998887777', $response->getContent());
        $this->assertSame(['id'], array_keys($response->json('data')));
    }
}
