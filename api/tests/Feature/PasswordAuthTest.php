<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Auth\Notifications\ResetPassword;

/**
 * The traditional email+password path, alongside Firebase — not every
 * environment has Firebase configured. Mirrors the rigor already applied to
 * AuthTest for the Firebase side.
 */
class PasswordAuthTest extends ApiTestCase
{
    public function test_registers_a_new_user_with_a_hashed_password(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Nina Rao',
            'email' => 'nina@example.test',
            'password' => 'Correct-Horse1',
            'password_confirmation' => 'Correct-Horse1',
        ]);

        $response->assertStatus(201)->assertJsonPath('data.is_new_user', true);

        $user = User::where('email', 'nina@example.test')->first();
        $this->assertNotNull($user);
        $this->assertTrue(Hash::check('Correct-Horse1', $user->password));
        $this->assertTrue($user->hasRole('user'));
    }

    public function test_cannot_register_with_a_weak_password(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Weak Password',
            'email' => 'weak@example.test',
            'password' => 'alllowercase',
            'password_confirmation' => 'alllowercase',
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.fields.password.0', fn ($msg) => is_string($msg));

        $this->assertNull(User::where('email', 'weak@example.test')->first());
    }

    public function test_cannot_register_with_an_email_already_in_use(): void
    {
        $this->makeUser(['tenant'], ['email' => 'taken@example.test']);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Someone',
            'email' => 'taken@example.test',
            'password' => 'Correct-Horse1',
            'password_confirmation' => 'Correct-Horse1',
        ])->assertStatus(422);
    }

    public function test_logs_in_with_correct_credentials(): void
    {
        $user = $this->makeUser(['tenant'], ['email' => 'login@example.test', 'password' => 'right-password']);

        $this->postJson('/api/v1/auth/login', ['email' => 'login@example.test', 'password' => 'right-password'])
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id);
    }

    public function test_rejects_a_wrong_password_without_revealing_which_part_was_wrong(): void
    {
        $this->makeUser(['tenant'], ['email' => 'login2@example.test', 'password' => 'right-password']);

        $this->postJson('/api/v1/auth/login', ['email' => 'login2@example.test', 'password' => 'wrong-password'])
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'invalid_credentials');
    }

    public function test_rejects_login_for_an_email_that_has_no_password_set(): void
    {
        // A Firebase-only account (no password) shouldn't be brute-forceable via the password endpoint.
        $this->makeUser(['tenant'], ['email' => 'firebase-only@example.test', 'password' => null]);

        $this->postJson('/api/v1/auth/login', ['email' => 'firebase-only@example.test', 'password' => 'anything'])
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'invalid_credentials');
    }

    public function test_forgot_password_gives_the_same_response_whether_or_not_the_email_exists(): void
    {
        Notification::fake();
        $this->makeUser(['tenant'], ['email' => 'exists@example.test']);

        $real = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'exists@example.test']);
        $fake = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.test']);

        $real->assertOk();
        $fake->assertOk();
        $this->assertSame($real->json('message'), $fake->json('message'));

        Notification::assertSentTo(User::where('email', 'exists@example.test')->first(), ResetPassword::class);
    }
}
