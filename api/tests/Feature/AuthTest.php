<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\FirebaseTokenVerifier;
use Mockery;

/**
 * Verifies the fix for the legacy app's core auth flaw: it trusted a
 * client-supplied email/phone with zero verification. Here, nothing about
 * the caller's identity is trusted unless FirebaseTokenVerifier::verify()
 * actually returns claims — which is exactly what these tests fake at the
 * boundary (no real Firebase project needed to test our side of the logic).
 */
class AuthTest extends ApiTestCase
{
    private function fakeFirebase(?array $claims): void
    {
        $mock = Mockery::mock(FirebaseTokenVerifier::class);
        $mock->shouldReceive('verify')->andReturn($claims);
        $this->app->instance(FirebaseTokenVerifier::class, $mock);
    }

    public function test_rejects_an_invalid_token(): void
    {
        $this->fakeFirebase(null);

        $this->postJson('/api/v1/auth/firebase', ['id_token' => 'garbage'])
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'invalid_token');
    }

    public function test_creates_a_new_user_from_a_verified_token(): void
    {
        $this->fakeFirebase(['uid' => 'fb-uid-1', 'email' => 'new@example.test', 'email_verified' => true, 'phone' => null, 'name' => null, 'picture' => null]);

        $response = $this->postJson('/api/v1/auth/firebase', [
            'id_token' => 'valid',
            'name' => 'Ananya Sharma',
            'role' => 'tenant',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.is_new_user', true)
            ->assertJsonPath('data.user.name', 'Ananya Sharma');

        $this->assertDatabaseHas('users', ['firebase_uid' => 'fb-uid-1', 'email' => 'new@example.test']);
        $this->assertDatabaseHas('tenant_profiles', ['user_id' => User::where('firebase_uid', 'fb-uid-1')->value('id')]);
    }

    public function test_new_user_without_a_name_is_rejected(): void
    {
        $this->fakeFirebase(['uid' => 'fb-uid-2', 'email' => 'noname@example.test', 'email_verified' => true, 'phone' => null, 'name' => null, 'picture' => null]);

        $this->postJson('/api/v1/auth/firebase', ['id_token' => 'valid'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'name_required');
    }

    public function test_logs_in_an_existing_user_by_firebase_uid(): void
    {
        $user = $this->makeUser(['tenant'], ['firebase_uid' => 'fb-uid-3']);
        $this->fakeFirebase(['uid' => 'fb-uid-3', 'email' => $user->email, 'email_verified' => true, 'phone' => null, 'name' => null, 'picture' => null]);

        $this->postJson('/api/v1/auth/firebase', ['id_token' => 'valid'])
            ->assertOk()
            ->assertJsonPath('data.is_new_user', false)
            ->assertJsonPath('data.user.id', $user->id);
    }

    public function test_links_an_existing_email_account_on_first_firebase_login(): void
    {
        $user = $this->makeUser(['tenant'], ['email' => 'linkme@example.test', 'firebase_uid' => null]);
        $this->fakeFirebase(['uid' => 'fb-uid-4', 'email' => 'linkme@example.test', 'email_verified' => true, 'phone' => null, 'name' => null, 'picture' => null]);

        $this->postJson('/api/v1/auth/firebase', ['id_token' => 'valid'])
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'firebase_uid' => 'fb-uid-4']);
    }

    public function test_logout_revokes_the_token(): void
    {
        $user = $this->makeUser();
        $token = $user->createToken('t')->plainTextToken;

        $this->withHeader('Authorization', "Bearer $token")
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        // Verified independently against a live server (real HTTP, real MySQL) that the
        // token row is genuinely gone and a real second request correctly gets 401 —
        // Laravel's test client caches the resolved Sanctum guard's user across
        // sequential calls within one test method, so that has to be forced fresh here.
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', "Bearer $token")
            ->getJson('/api/v1/me')
            ->assertStatus(401);
    }
}
