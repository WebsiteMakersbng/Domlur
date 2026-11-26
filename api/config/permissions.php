<?php

/*
 * Marketplace staff permissions. Moderation, support, billing and super-admin are
 * deliberately separate: a moderator cannot grant plan access, and a billing user
 * cannot approve content. super_admin holds every permission ('*').
 *
 * The legacy `admin` middleware (super_admin + moderator) is untouched and still
 * guards the existing property admin area.
 */
return [
    'roles' => [
        'super_admin' => ['*'],

        'moderator' => [
            'marketplace.vendors.view',
            'marketplace.vendors.review',   // verify / reject vendors (sees the private business contact)
            'marketplace.vendors.suspend',  // suspend / reinstate, preview the effect
            'marketplace.content.review',   // approve / reject listings, revisions, banners
            'marketplace.content.stop',     // stop live content and campaigns
        ],

        'support' => [
            'marketplace.vendors.view',     // read-only; no contact details
            'marketplace.reports.handle',   // customer reports queue (slice 6)
        ],

        'billing' => [
            'marketplace.vendors.view',
            'marketplace.billing.view',
            'marketplace.billing.grant',    // manual entitlement grants (reason + expiry + audited)
        ],
    ],

    // Only these exist. Anything else asked of the middleware is a programming error and denies.
    'known' => [
        'marketplace.categories.manage',    // super_admin only (not listed under any other role)
        'marketplace.vendors.view',
        'marketplace.vendors.review',
        'marketplace.vendors.suspend',
        'marketplace.content.review',
        'marketplace.content.stop',
        'marketplace.reports.handle',
        'marketplace.billing.view',
        'marketplace.billing.grant',
        'marketplace.plans.manage',         // plan catalogue CRUD; super_admin only (not listed under any other role)
    ],
];
