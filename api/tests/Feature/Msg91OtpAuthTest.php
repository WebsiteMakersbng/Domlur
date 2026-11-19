<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;

class Msg91OtpAuthTest extends ApiTestCase
{
    private function fakeMsg91(string $type, string $message): void
    {
        Http::fake([
            'control.msg91.com/api/v5/widget/verifyAccessToken' => Http::response([
                'type' => $type,
                'message' => $message,
            ]),
        ]);
    }

    public function test_rejects_a_token_msg91_does_not_confirm(): void
    {
        $this->fakeMsg91('error', 'invalid access token');

        $this->postJson('/api/v1/auth/msg91/verify', ['access_token' => 'bad-token'])
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'invalid_otp');
    }

    public function test_logs_in_an_existing_user_by_verified_phone(): void
    {
        $user = $this->makeUser(['user'], ['phone' => '9876543210']);
        $this->fakeMsg91('success', '919876543210');

        $this->postJson('/api/v1/auth/msg91/verify', ['access_token' => 'good-token'])
            ->assertOk()
            ->assertJsonPath('data.is_new_user', false)
            ->assertJsonPath('data.user.id', $user->id);

        $this->assertNotNull($user->fresh()->phone_verified_at);
    }

    public function test_new_number_needs_a_name_then_creates_the_account(): void
    {
        $this->fakeMsg91('success', '918148983135');

        $verify = $this->postJson('/api/v1/auth/msg91/verify', ['access_token' => 'good-token'])
            ->assertOk()
            ->assertJsonPath('data.needs_name', true);

        $verifiedToken = $verify->json('data.verified_token');

        $this->postJson('/api/v1/auth/msg91/complete-signup', [
            'verified_token' => $verifiedToken,
            'name' => 'New Tenant',
        ])
            ->assertOk()
            ->assertJsonPath('data.is_new_user', true)
            ->assertJsonPath('data.user.name', 'New Tenant')
            ->assertJsonPath('data.user.phone', '8148983135');
    }

    public function test_a_stale_or_unknown_verified_token_is_rejected(): void
    {
        $this->postJson('/api/v1/auth/msg91/complete-signup', [
            'verified_token' => 'never-issued',
            'name' => 'Nobody',
        ])->assertStatus(401);
    }
}
