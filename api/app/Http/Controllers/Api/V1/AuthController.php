<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Role;
use App\Http\Controllers\Controller;
use App\Models\TenantProfile;
use App\Models\User;
use App\Services\Auth\FirebaseTokenVerifier;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function __construct(private FirebaseTokenVerifier $firebase) {}

    /**
     * Single entry point for both login methods Firebase gives us — Google
     * and phone/SMS OTP. The client authenticates with Firebase directly
     * (its SDK handles the OAuth popup / OTP+reCAPTCHA flow) and hands us
     * the resulting ID token; we verify it server-side before trusting
     * anything in it. This is the one endpoint both the web app and the
     * mobile app call, regardless of which Firebase method the user picked.
     */
    public function firebase(Request $request)
    {
        $data = $request->validate([
            'id_token' => ['required', 'string'],
            // Only used the first time we see this identity, to create the account.
            'name' => ['sometimes', 'string', 'max:150'],
            // property_manager is NOT selectable here — that's behind the
            // pm_applications approval flow, not a signup-time choice.
            'role' => ['sometimes', 'in:tenant'],
        ]);

        $claims = $this->firebase->verify($data['id_token']);
        if (! $claims) {
            return ApiResponse::error('invalid_token', 'That sign-in could not be verified. Please try again.', 401);
        }

        $user = User::where('firebase_uid', $claims['uid'])->first();

        if (! $user && $claims['email']) {
            $user = User::whereNull('firebase_uid')->where('email', $claims['email'])->first();
        }
        if (! $user && $claims['phone']) {
            $user = User::whereNull('firebase_uid')->where('phone', $this->normalizePhone($claims['phone']))->first();
        }

        $isNew = ! $user;
        if ($user && $user->status === 'suspended') {
            return ApiResponse::error('account_suspended', 'This account has been suspended.', 403);
        }

        if ($user) {
            $user->fill([
                'firebase_uid' => $claims['uid'],
                'email' => $user->email ?? $claims['email'],
                'phone' => $user->phone ?? $this->normalizePhone($claims['phone']),
                'email_verified_at' => $claims['email_verified'] ? ($user->email_verified_at ?? now()) : $user->email_verified_at,
                'phone_verified_at' => $claims['phone'] ? ($user->phone_verified_at ?? now()) : $user->phone_verified_at,
            ])->save();
        } else {
            $name = $data['name'] ?? $claims['name'];
            if (! $name) {
                return ApiResponse::error('name_required', 'We need your name to create your account.', 422);
            }

            $user = User::create([
                'name' => $name,
                'email' => $claims['email'],
                'phone' => $this->normalizePhone($claims['phone']),
                'firebase_uid' => $claims['uid'],
                'status' => 'active',
                // Google/phone are provider-verified by nature; email/password isn't until
                // Firebase's own verification link is clicked — email_verified reflects that.
                'email_verified_at' => $claims['email_verified'] ? now() : null,
                'phone_verified_at' => $claims['phone'] ? now() : null,
            ]);

            // Every signup gets the base `user` role (browse/favorite/apply
            // only); `tenant` is attached additionally when requested.
            $roleSlugs = [Role::USER];
            if (($data['role'] ?? null) === Role::TENANT) {
                $roleSlugs[] = Role::TENANT;
            }
            $user->roles()->attach(Role::whereIn('slug', $roleSlugs)->pluck('id'));

            if ($user->hasRole(Role::TENANT)) {
                TenantProfile::create(['user_id' => $user->id]);
            }
        }

        $token = $user->createToken('api')->plainTextToken;

        return ApiResponse::ok([
            'token' => $token,
            'is_new_user' => $isNew,
            'user' => $this->userPayload($user),
        ], message: $isNew ? 'Welcome to Domlur.com!' : 'Welcome back!');
    }

    /**
     * India-specific alternative to Firebase's phone auth, which TRAI/DLT
     * carrier-level SMS blocking makes unreliable for +91 numbers regardless
     * of Firebase config — confirmed this session on both web and Android.
     * The client sends OTPs itself via MSG91's widget SDK (send/verify UI is
     * entirely on their side); this endpoint only re-verifies the resulting
     * access-token server-side before trusting it, the same reason Firebase
     * ID tokens are verified here rather than taken at face value.
     */
    public function verifyMsg91Otp(Request $request)
    {
        $data = $request->validate(['access_token' => ['required', 'string']]);

        $response = Http::acceptJson()->asJson()->post('https://control.msg91.com/api/v5/widget/verifyAccessToken', [
            'authkey' => config('services.msg91.auth_key'),
            'access-token' => $data['access_token'],
        ]);
        $body = $response->json() ?? [];

        if (($body['type'] ?? null) !== 'success') {
            // TEMPORARY: surfacing MSG91's raw response to diagnose why
            // verification is failing — remove once confirmed working.
            return ApiResponse::error('invalid_otp', 'DEBUG '.json_encode($body), 401);
        }

        // MSG91's identifier includes the country code without "+" (e.g.
        // 9198765XXXXX) — normalizePhone() already strips to the last 10
        // digits, same treatment Firebase's phone claim gets above.
        $phone = $this->normalizePhone((string) ($body['message'] ?? ''));
        if ($phone === null || strlen($phone) !== 10) {
            return ApiResponse::error('invalid_otp', 'Could not read a valid phone number from that verification.', 401);
        }

        $user = User::where('phone', $phone)->first();
        if ($user && $user->status === 'suspended') {
            return ApiResponse::error('account_suspended', 'This account has been suspended.', 403);
        }
        if ($user) {
            if (! $user->phone_verified_at) {
                $user->forceFill(['phone_verified_at' => now()])->save();
            }
            $token = $user->createToken('api')->plainTextToken;

            return ApiResponse::ok([
                'token' => $token,
                'is_new_user' => false,
                'user' => $this->userPayload($user),
            ], message: 'Welcome back!');
        }

        // New number — a short-lived proof-of-ownership token so the
        // name-collection step doesn't need the OTP re-entered, mirroring how
        // Google's flow retries with just a name once Firebase has already
        // verified the identity.
        $verifiedToken = Str::random(40);
        Cache::put("phone_verified:{$verifiedToken}", $phone, now()->addMinutes(10));

        return ApiResponse::ok(['needs_name' => true, 'verified_token' => $verifiedToken]);
    }

    /**
     * Admin-panel-only OTP login. Same MSG91 access-token verification as
     * verifyMsg91Otp(), but it never creates accounts and only issues a token
     * to an existing super_admin/moderator whose phone matches.
     */
    public function verifyAdminOtp(Request $request)
    {
        $data = $request->validate(['access_token' => ['required', 'string']]);

        $response = Http::acceptJson()->asJson()->post('https://control.msg91.com/api/v5/widget/verifyAccessToken', [
            'authkey' => config('services.msg91.auth_key'),
            'access-token' => $data['access_token'],
        ]);
        $body = $response->json() ?? [];

        if (($body['type'] ?? null) !== 'success') {
            return ApiResponse::error('invalid_otp', 'That code is incorrect or expired.', 401);
        }

        $phone = $this->normalizePhone((string) ($body['message'] ?? ''));
        $user = $phone && strlen($phone) === 10 ? User::where('phone', $phone)->first() : null;

        if (! $user || $user->status !== 'active' || ! $user->isAdmin()) {
            return ApiResponse::error('not_admin', 'This number is not authorised for the admin panel.', 403);
        }

        if (! $user->phone_verified_at) {
            $user->forceFill(['phone_verified_at' => now()])->save();
        }

        return ApiResponse::ok([
            'token' => $user->createToken('api')->plainTextToken,
            'is_new_user' => false,
            'user' => $this->userPayload($user),
        ], message: 'Welcome back!');
    }

    public function completePhoneSignup(Request $request)
    {
        $data = $request->validate([
            'verified_token' => ['required', 'string'],
            'name' => ['required', 'string', 'max:150'],
            'role' => ['sometimes', 'in:tenant'],
        ]);

        $phone = Cache::pull("phone_verified:{$data['verified_token']}");
        if (! $phone) {
            return ApiResponse::error('otp_expired', 'That verification expired. Please start again.', 401);
        }

        $user = User::where('phone', $phone)->first();
        if ($user && $user->status === 'suspended') {
            return ApiResponse::error('account_suspended', 'This account has been suspended.', 403);
        }
        if (! $user) {
            $user = User::create([
                'name' => $data['name'],
                'phone' => $phone,
                'status' => 'active',
                'phone_verified_at' => now(),
            ]);

            $roleSlugs = [Role::USER];
            if (($data['role'] ?? null) === Role::TENANT) {
                $roleSlugs[] = Role::TENANT;
            }
            $user->roles()->attach(Role::whereIn('slug', $roleSlugs)->pluck('id'));

            if ($user->hasRole(Role::TENANT)) {
                TenantProfile::create(['user_id' => $user->id]);
            }
        }

        $token = $user->createToken('api')->plainTextToken;

        return ApiResponse::ok([
            'token' => $token,
            'is_new_user' => true,
            'user' => $this->userPayload($user),
        ], message: 'Welcome to Domlur.com!');
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return ApiResponse::ok(['logged_out' => true]);
    }

    private function normalizePhone(?string $raw): ?string
    {
        if (! $raw) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $raw);

        return strlen($digits) > 10 ? substr($digits, -10) : $digits;
    }

    public static function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            // Google sign-in never gives us a phone number (Google OAuth doesn't
            // expose one) — until they add it themselves, the account is missing
            // a contact channel every other signup method already requires.
            'phone_required' => is_null($user->phone) && ! is_null($user->firebase_uid),
            // API shape change: plural, since a user can hold multiple roles now.
            'roles' => $user->roles()->pluck('slug'),
            // Marketplace staff permissions (empty for everyone who is not marketplace staff).
            'permissions' => $user->permissions(),
            'is_verified' => (bool) ($user->email_verified_at || $user->phone_verified_at),
        ];
    }
}
