<?php

return [
    // Alert Management shows only alerts active on or after this date (IST). Empty = show all.
    'show_from' => env('ALERTS_SHOW_FROM', '2026-12-16'),

    // Sent as 'urls' by GET /api/alert-management/alerts and /counts.
    'api_urls' => [
        'uat'        => 'https://unified.agiletech.net.in',
        'production' => 'https://vss.cwcnewiot.in',
    ],
];
