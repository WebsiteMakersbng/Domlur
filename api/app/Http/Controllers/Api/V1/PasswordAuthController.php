<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

/**
 * The traditional email+password path, alongside Firebase — not every
 * environment has Firebase configured, and some users just want email/password.
 * Shares the same account/role model as the Firebase path: a user created here
 * can later sign in with Google using the same email and the accounts merge,
 * exactly like AuthController::firebase() already does for two Firebase
 * providers on one email.
 */
class PasswordAuthController extends Controller
{
    public function register(Request $request)
    {
        $this->normaliseEmail($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->mixedCase()->numbers()],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'status' => 'active',
        ]);

        $user->roles()->attach(Role::where('slug', Role::USER)->value('id'));

        $token = $user->createToken('api')->plainTextToken;

        return ApiResponse::ok([
            'token' => $token,
            'is_new_user' => true,
            'user' => AuthController::userPayload($user),
        ], message: 'Welcome to Domlur.com!', status: 201);
    }

    public function login(Request $request)
    {
        $this->normaliseEmail($request);
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! $user->password || ! Hash::check($data['password'], $user->password)) {
            return ApiResponse::error('invalid_credentials', 'That email and password don\'t match.', 401);
        }

        if ($user->status === 'suspended') {
            return ApiResponse::error('account_suspended', 'This account has been suspended.', 403);
        }

        $token = $user->createToken('api')->plainTextToken;

        return ApiResponse::ok([
            'token' => $token,
            'is_new_user' => false,
            'user' => AuthController::userPayload($user),
        ], message: 'Welcome back!');
    }

    /** Always the same response whether or not the email exists — no confirming which emails are registered. */
    public function forgotPassword(Request $request)
    {
        $this->normaliseEmail($request);
        $request->validate(['email' => ['required', 'email']]);

        Password::sendResetLink($request->only('email'));

        return ApiResponse::ok([], message: 'If an account exists for that email, a reset link is on its way.');
    }

    public function resetPassword(Request $request)
    {
        $this->normaliseEmail($request);
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->mixedCase()->numbers()],
        ]);

        $status = Password::reset(
            $data,
            function (User $user, string $password) {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                // Sign out every existing session: a reset is often done because the old password leaked.
                $user->tokens()->delete();
                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return ApiResponse::error('invalid_reset_token', 'That reset link is invalid or has expired.', 422);
        }

        return ApiResponse::ok([], message: 'Password updated — you can log in now.');
    }

    /** Emails are stored lower-case, so "Vendor@Example.com" and "vendor@example.com" are one account on every database. */
    private function normaliseEmail(Request $request): void
    {
        if (is_string($email = $request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($email))]);
        }
    }
}
