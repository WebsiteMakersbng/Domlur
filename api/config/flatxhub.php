<?php

return [
    // Free contact-reveal quota — the metered pattern proven in the earlier
    // demo: browsing and full listing detail stay public, only the poster's
    // phone number is gated and rate-limited.
    'quota' => [
        'free_contact_reveals' => 5,
    ],

    // Public enquiry form (POST /api/v1/leads) submission caps, per signed-in user or IP.
    'leads' => [
        'throttle_per_minute' => (int) env('LEADS_THROTTLE_PER_MINUTE', 5),
        'throttle_per_hour' => (int) env('LEADS_THROTTLE_PER_HOUR', 30),
    ],

    'pagination' => [
        'per_page' => 20,
        'max_per_page' => 60,
    ],
];
