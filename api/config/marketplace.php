<?php

return [
    // Master switch for the directory marketplace. Off by default: with it off,
    // every /marketplace and /admin/marketplace route answers 404 and nothing
    // about the existing property product changes.
    'enabled' => (bool) env('MARKETPLACE_ENABLED', false),

    // Sandbox/demo defaults for manual entitlement grants. Real plan prices and quotas are
    // client decisions (docs/marketplace/00-baseline.md Q4) and become plan versions in slice 3.
    'entitlement' => [
        'days' => 30,
        'listing_limit' => 5,
        'banner_limit' => 1,
    ],

    // Marketplace billing (slice 3). Sandbox only: there is no live payment gateway in this codebase.
    // This is deliberately separate from rent payments (services.razorpay / RentPaymentController).
    'billing' => [
        // Live checkout is OFF and cannot be switched on by configuration alone: no live gateway exists, so
        // setting this to true only makes order creation answer 503 live_checkout_unavailable.
        'live_checkout' => (bool) env('MARKETPLACE_LIVE_CHECKOUT', false),
        // Lets a signed-in payer trigger a SIGNED sandbox payment event for their own order through the same
        // verification path as the real webhook. Off by default; turn on for demos and tests only.
        'simulator' => (bool) env('MARKETPLACE_BILLING_SIMULATOR', false),
        // HMAC-SHA256 secret that signs sandbox provider events. Unrelated to RAZORPAY_WEBHOOK_SECRET.
        // With no secret configured the webhook refuses every request (503): it never accepts unsigned events.
        'webhook_secret' => env('MARKETPLACE_BILLING_WEBHOOK_SECRET'),
        'provider' => 'sandbox',
        // Reminder thresholds, in days before a plan window ends.
        'reminder_days' => [7, 3, 1],
    ],

    'banners' => [
        // Seconds a banner approval waits for another approval of the same placement before answering 503.
        'approval_lock_wait' => 10,
        // home_top: the strip under the home hero. browse_top: the ad row above the property results, mirroring the
        // marketplace directory layout. Both are wide strips, so they share the ratio bounds below.
        'placements' => ['home_top', 'browse_top'],
        'max_kb' => 1024,
        'min_width' => 600,
        'max_width' => 2000,
        'min_ratio' => 5,   // width / height; the home_top strip is ~10.8:1 (970x90)
        'max_ratio' => 12,
        // Links to messaging / contact services would let an ad bypass the protected-contact rules.
        'blocked_hosts' => ['wa.me', 'whatsapp.com', 'api.whatsapp.com', 't.me', 'telegram.me', 'signal.me', 'm.me'],
    ],

    'pagination' => [
        'per_page' => 12,
        'max_per_page' => 48,
    ],
];
