<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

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

    public function test_email_case_does_not_create_a_second_account_and_login_ignores_it(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Vendor Demo', 'email' => 'Vendor.Demo@Example.test',
            'password' => 'Correct-Horse1', 'password_confirmation' => 'Correct-Horse1',
        ])->assertCreated()->assertJsonPath('data.user.email', 'vendor.demo@example.test');

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Vendor Again', 'email' => 'vendor.demo@example.test',
            'password' => 'Correct-Horse1', 'password_confirmation' => 'Correct-Horse1',
        ])->assertStatus(422)->assertJsonValidationErrors(['email'], 'error.fields');

        $this->postJson('/api/v1/auth/login', ['email' => ' VENDOR.DEMO@example.test ', 'password' => 'Correct-Horse1'])->assertOk();
        $this->assertSame(1, User::where('email', 'vendor.demo@example.test')->count());
    }

    public function test_registration_validates_every_field(): void
    {
        $ok = ['name' => 'Asha Vendor', 'email' => 'asha@example.test', 'password' => 'Correct-Horse1', 'password_confirmation' => 'Correct-Horse1'];

        $this->postJson('/api/v1/auth/register', [])->assertStatus(422)->assertJsonValidationErrors(['name', 'email', 'password'], 'error.fields');
        $this->postJson('/api/v1/auth/register', array_merge($ok, ['email' => 'not-an-email']))->assertStatus(422);
        $this->postJson('/api/v1/auth/register', array_merge($ok, ['name' => 'A']))->assertStatus(422);
        $this->postJson('/api/v1/auth/register', array_merge($ok, ['password_confirmation' => 'Different-Horse1']))->assertStatus(422);
        foreach (['Short1A', 'nouppercase1', 'NOLOWERCASE1', 'NoNumbersHere'] as $weak) {
            $this->postJson('/api/v1/auth/register', array_merge($ok, ['password' => $weak, 'password_confirmation' => $weak]))
                ->assertStatus(422)->assertJsonValidationErrors(['password'], 'error.fields');
        }
        $this->assertSame(0, User::where('email', 'asha@example.test')->count());
    }

    public function test_a_suspended_account_cannot_log_in_and_its_sessions_are_revoked(): void
    {
        $user = $this->makeUser(['user'], ['email' => 'suspended@example.test', 'password' => 'Right-password1', 'status' => 'suspended']);

        $this->postJson('/api/v1/auth/login', ['email' => 'suspended@example.test', 'password' => 'Right-password1'])
            ->assertForbidden()->assertJsonPath('error.code', 'account_suspended');
        // A wrong password still says nothing about the account state.
        $this->postJson('/api/v1/auth/login', ['email' => 'suspended@example.test', 'password' => 'wrong'])
            ->assertStatus(401)->assertJsonPath('error.code', 'invalid_credentials');
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_a_suspended_account_cannot_sign_in_with_a_phone_code(): void
    {
        $this->makeUser(['user'], ['phone' => '9876500000', 'status' => 'suspended']);
        Http::fake(['control.msg91.com/*' => Http::response(['type' => 'success', 'message' => '919876500000'])]);

        $this->postJson('/api/v1/auth/msg91/verify', ['access_token' => 'good-token'])
            ->assertForbidden()->assertJsonPath('error.code', 'account_suspended');
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_resetting_the_password_signs_out_every_session_and_the_link_works_once(): void
    {
        Notification::fake();
        $user = $this->makeUser(['user'], ['email' => 'reset@example.test', 'password' => 'Old-password1']);
        $user->createToken('phone');
        $user->createToken('laptop');

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'Reset@Example.test'])->assertOk();
        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $this->postJson('/api/v1/auth/reset-password', ['token' => $token, 'email' => 'reset@example.test', 'password' => 'weak', 'password_confirmation' => 'weak'])
            ->assertStatus(422)->assertJsonValidationErrors(['password'], 'error.fields');
        $this->postJson('/api/v1/auth/reset-password', ['token' => 'wrong', 'email' => 'reset@example.test', 'password' => 'New-password1', 'password_confirmation' => 'New-password1'])
            ->assertStatus(422)->assertJsonPath('error.code', 'invalid_reset_token');
        $this->assertSame(2, $user->tokens()->count());

        $this->postJson('/api/v1/auth/reset-password', ['token' => $token, 'email' => 'reset@example.test', 'password' => 'New-password1', 'password_confirmation' => 'New-password1'])->assertOk();
        $this->assertSame(0, $user->tokens()->count());
        $this->postJson('/api/v1/auth/login', ['email' => 'reset@example.test', 'password' => 'Old-password1'])->assertStatus(401);
        $this->postJson('/api/v1/auth/login', ['email' => 'reset@example.test', 'password' => 'New-password1'])->assertOk();

        // The same link cannot be used again.
        $this->postJson('/api/v1/auth/reset-password', ['token' => $token, 'email' => 'reset@example.test', 'password' => 'Another-pass1', 'password_confirmation' => 'Another-pass1'])
            ->assertStatus(422);
    }

    public function test_profile_email_cannot_take_another_accounts_email(): void
    {
        $this->makeUser(['user'], ['email' => 'first@example.test']);
        $second = $this->makeUser(['user'], ['email' => 'second@example.test']);

        $this->actingAs($second)->putJson('/api/v1/me', ['email' => 'first@example.test'])
            ->assertStatus(422)->assertJsonValidationErrors(['email'], 'error.fields');
        $this->actingAs($second)->putJson('/api/v1/me', ['email' => 'second@example.test'])->assertOk();
    }
}
