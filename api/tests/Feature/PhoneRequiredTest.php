<?php

namespace Tests\Feature;

class PhoneRequiredTest extends ApiTestCase
{
    public function test_google_user_without_a_phone_is_flagged_as_phone_required(): void
    {
        $user = $this->makeUser(['user'], ['phone' => null, 'firebase_uid' => 'firebase-uid-1']);

        $this->actingAs($user)->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.phone_required', true);
    }

    public function test_password_user_without_a_phone_is_not_flagged(): void
    {
        $user = $this->makeUser(['user'], ['phone' => null]);

        $this->actingAs($user)->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.phone_required', false);
    }

    public function test_google_user_can_add_a_phone_and_the_flag_clears(): void
    {
        $user = $this->makeUser(['user'], ['phone' => null, 'firebase_uid' => 'firebase-uid-2']);

        $this->actingAs($user)->putJson('/api/v1/me', ['phone' => '9876543210'])
            ->assertOk()
            ->assertJsonPath('data.phone', '9876543210')
            ->assertJsonPath('data.phone_required', false);
    }

    public function test_phone_must_be_a_valid_10_digit_number(): void
    {
        $user = $this->makeUser(['user'], ['phone' => null, 'firebase_uid' => 'firebase-uid-3']);

        $this->actingAs($user)->putJson('/api/v1/me', ['phone' => '123'])
            ->assertStatus(422);
    }

    public function test_phone_must_be_unique(): void
    {
        $this->makeUser(['user'], ['phone' => '9876543210']);
        $user = $this->makeUser(['user'], ['phone' => null, 'firebase_uid' => 'firebase-uid-4']);

        $this->actingAs($user)->putJson('/api/v1/me', ['phone' => '9876543210'])
            ->assertStatus(422);
    }
}
