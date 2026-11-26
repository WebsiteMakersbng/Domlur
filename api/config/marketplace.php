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

    // One optional video per service. The web server and PHP must accept uploads this large too
    // (upload_max_filesize and post_max_size in php.ini, client_max_body_size in nginx).
    'video' => [
        'max_mb' => (int) env('MARKETPLACE_VIDEO_MAX_MB', 50),
    ],

    'banners' => [
        // Seconds a banner approval waits for another approval of the same placement before answering 503.
        'approval_lock_wait' => 10,
        // home_hero: the rotating sponsor card under the home search (up to three at once). home_top: a single strip under the home hero. browse_top: the ad row above the property results, mirroring the
        // marketplace directory layout. Both are wide strips, so they share the ratio bounds below.
        'placements' => ['home_top', 'home_hero', 'browse_top'],
        // A category's own results page is a placement too: "cat:<category slug>", e.g. "cat:vehicles". It is not listed
        // above because categories are data (staff can add one without a deploy); BannerPlacement validates it instead.
        'category_placement_prefix' => 'cat:',
        // How many APPROVED banners may overlap in time in one placement. The home hero strip is a single sponsor; the
        // result pages rotate a few. A placement not listed here holds one.
        'slot_capacity' => ['home_top' => 1, 'home_hero' => 3, 'browse_top' => 3, 'category' => 3],
        'max_kb' => 1024,
        'min_width' => 600,
        'max_width' => 2000,
        'min_ratio' => 5,   // width / height; 5:1 (1900x380) fills the banner frame, thinner strips are shown whole
        'max_ratio' => 12,
        // Links to messaging / contact services would let an ad bypass the protected-contact rules.
        'blocked_hosts' => ['wa.me', 'whatsapp.com', 'api.whatsapp.com', 't.me', 'telegram.me', 'signal.me', 'm.me'],
    ],

    // The categories the home page "Featured" row draws from, in display order: the newest listing of each.
    'featured_categories' => ['restaurants', 'clinics-hospitals', 'gyms-fitness', 'grocery-stores', 'salons-spas', 'home-services', 'real-estate', 'pg-rentals'],

    'pagination' => [
        'per_page' => 12,
        'max_per_page' => 48,
    ],

    // Requests per minute from one IP on the public directory. Pictures have their own, larger allowance: one results
    // page loads up to a dozen photos and three banners, which would otherwise use up the page-data allowance in a few
    // views and leave the directory empty. The environment overrides exist for the disposable browser-test API.
    'rate_limits' => [
        'public_per_minute' => (int) env('MARKETPLACE_PUBLIC_PER_MINUTE', 120),
        'media_per_minute' => (int) env('MARKETPLACE_MEDIA_PER_MINUTE', 600),
    ],
];
