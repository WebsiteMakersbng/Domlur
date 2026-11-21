<?php

return [
    // Master switch for the directory marketplace. Off by default: with it off,
    // every /marketplace and /admin/marketplace route answers 404 and nothing
    // about the existing property product changes.
    'enabled' => (bool) env('MARKETPLACE_ENABLED', false),

    'pagination' => [
        'per_page' => 12,
        'max_per_page' => 48,
    ],
];
