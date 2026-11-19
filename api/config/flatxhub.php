<?php

return [
    // Free contact-reveal quota — the metered pattern proven in the earlier
    // demo: browsing and full listing detail stay public, only the poster's
    // phone number is gated and rate-limited.
    'quota' => [
        'free_contact_reveals' => 5,
    ],

    'pagination' => [
        'per_page' => 20,
        'max_per_page' => 60,
    ],
];
