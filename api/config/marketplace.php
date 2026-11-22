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

    'banners' => [
        // Seconds a banner approval waits for another approval of the same placement before answering 503.
        'approval_lock_wait' => 10,
        'placements' => ['home_top'],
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
