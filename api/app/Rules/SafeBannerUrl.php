<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Banner click-through URLs: https only, a real public hostname, no embedded credentials,
 * and not a messaging/contact service (which would bypass protected contacts).
 */
class SafeBannerUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || strlen($value) > 500) {
            $fail('The :attribute must be a URL of at most 500 characters.');

            return;
        }

        $parts = parse_url($value);
        if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            $fail('The :attribute must be a full https:// link.');

            return;
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            $fail('The :attribute must not contain a username or password.');

            return;
        }

        $host = strtolower(rtrim($parts['host'], '.'));
        $isIp = filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false;
        if ($isIp || $host === 'localhost' || ! str_contains($host, '.') || preg_match('/\.(local|internal|localhost|test|invalid)$/', $host)) {
            $fail('The :attribute must use a public website address, not an IP address or local host.');

            return;
        }

        // Short or alternative IP spellings (127.1, 0x7f.1, 2130706433, 017700000001) are not real hostnames:
        // a public name always ends in a label that starts with a letter.
        if (preg_match('/^(0x[0-9a-f]+|\d+)(\.(0x[0-9a-f]+|\d+))*$/i', $host) || ! preg_match('/\.[a-z][a-z0-9-]*$/i', $host)) {
            $fail('The :attribute must use a public website address, not an IP address or local host.');

            return;
        }

        foreach (config('marketplace.banners.blocked_hosts', []) as $blocked) {
            if ($host === $blocked || str_ends_with($host, '.'.$blocked)) {
                $fail('The :attribute cannot point to a messaging or contact service.');

                return;
            }
        }
    }
}
