<?php

namespace App\Services\Auth;

use Kreait\Firebase\Auth as FirebaseAuth;
use Kreait\Firebase\Exception\Auth\FailedToVerifyToken;
use Kreait\Firebase\Factory;

/**
 * Verifies a Firebase ID token server-side before we ever trust the
 * identity it claims.
 *
 * This is the fix for the legacy rentx app's core auth flaw: it trusted a
 * client-supplied email/phone with zero verification (anyone could POST any
 * email and be logged in as them). Firebase does the actual authentication
 * (Google OAuth, phone/SMS OTP with reCAPTCHA); our job is only to check
 * that the ID token the client hands us is a real, unexpired, correctly
 * signed token for OUR Firebase project — never to trust client claims
 * directly.
 */
class FirebaseTokenVerifier
{
    private ?FirebaseAuth $auth = null;

    private function auth(): FirebaseAuth
    {
        if ($this->auth) {
            return $this->auth;
        }

        $credentials = config('services.firebase.credentials');
        if (! $credentials || ! file_exists($credentials)) {
            throw new \RuntimeException(
                'Firebase service account credentials not configured. Set FIREBASE_CREDENTIALS in .env '
                . 'to the path of a service account JSON file (Firebase Console -> Project Settings -> '
                . 'Service Accounts -> Generate new private key).'
            );
        }

        return $this->auth = (new Factory)->withServiceAccount($credentials)->createAuth();
    }

    /**
     * @return array{uid:string,email:?string,email_verified:bool,phone:?string,name:?string,picture:?string}|null
     *         Null means the token was invalid, expired, or for the wrong project — never trust
     *         anything about the caller's identity when this returns null.
     */
    public function verify(string $idToken): ?array
    {
        try {
            $verified = $this->auth()->verifyIdToken($idToken);
        } catch (FailedToVerifyToken) {
            return null;
        }

        $claims = $verified->claims();

        return [
            'uid' => $claims->get('sub'),
            'email' => $claims->get('email'),
            // Google/phone sign-in both prove ownership inherently; email/password does not —
            // Firebase only flips this true once the user clicks the verification link it sends.
            'email_verified' => (bool) $claims->get('email_verified', false),
            'phone' => $claims->get('phone_number'),
            'name' => $claims->get('name'),
            'picture' => $claims->get('picture'),
        ];
    }
}
