<?php

namespace Tests\Feature;

class TechnicianCreationTest extends ApiTestCase
{
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ravi Kumar',
            'phone' => '9812345678',
            'email' => 'ravi.kumar+test@example.test',
            'password' => 'Correct-Horse1',
            'password_confirmation' => 'Correct-Horse1',
            'type' => 'plumber',
        ], $overrides);
    }

    public function test_pm_can_create_a_technician_with_a_real_login(): void
    {
        $pm = $this->makeUser(['property_manager']);

        $response = $this->actingAs($pm)->postJson('/api/v1/technicians', $this->validPayload());

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Ravi Kumar')
            ->assertJsonPath('data.type', 'plumber')
            ->assertJsonPath('data.status', 'active');

        // The whole point: the account this creates must actually be able to
        // sign in — the old phone-only/no-password shape left it locked out
        // under Firebase-or-password auth.
        $this->postJson('/api/v1/auth/login', [
            'email' => 'ravi.kumar+test@example.test',
            'password' => 'Correct-Horse1',
        ])->assertOk()->assertJsonPath('data.user.roles', fn ($roles) => in_array('technician', $roles, true));
    }

    public function test_a_non_pm_cannot_create_a_technician(): void
    {
        $tenant = $this->makeUser(['tenant']);

        $this->actingAs($tenant)
            ->postJson('/api/v1/technicians', $this->validPayload())
            ->assertForbidden();
    }

    public function test_type_is_required_and_must_be_a_known_value(): void
    {
        $pm = $this->makeUser(['property_manager']);

        $this->actingAs($pm)
            ->postJson('/api/v1/technicians', $this->validPayload(['type' => null]))
            ->assertStatus(422);

        $this->actingAs($pm)
            ->postJson('/api/v1/technicians', $this->validPayload(['type' => 'astrologer']))
            ->assertStatus(422);
    }

    public function test_duplicate_email_or_phone_is_rejected(): void
    {
        $pm = $this->makeUser(['property_manager']);
        $this->actingAs($pm)->postJson('/api/v1/technicians', $this->validPayload())->assertCreated();

        $this->actingAs($pm)
            ->postJson('/api/v1/technicians', $this->validPayload(['phone' => '9999999999']))
            ->assertStatus(422); // duplicate email

        $this->actingAs($pm)
            ->postJson('/api/v1/technicians', $this->validPayload(['email' => 'someone.else@example.test']))
            ->assertStatus(422); // duplicate phone
    }

    public function test_types_endpoint_returns_the_known_list(): void
    {
        $pm = $this->makeUser(['property_manager']);

        $this->actingAs($pm)->getJson('/api/v1/technicians/types')
            ->assertOk()
            ->assertJsonFragment(['plumber'])
            ->assertJsonFragment(['electrician']);
    }
}
