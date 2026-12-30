<?php

/*
| API Monitor (/monitor). Only real traffic is recorded, nothing extra is called.
| Bodies, query strings, tokens and passwords are never stored; only a failed
| response keeps up to `excerpt_chars` characters, masked.
*/
return [

    'enabled' => env('API_MONITOR_ENABLED', true),

    // Anything slower than this (ms) shows as "Slow".
    'slow_ms' => 1000,

    'keep_days' => 7,

    'excerpt_chars' => 1000,

    // Bodies bigger than this are not parsed for the bad-response rules (only "empty" is checked).
    'max_parse_bytes' => 2 * 1024 * 1024,

    // Paths never logged or counted (the monitor's own traffic).
    'ignore_paths' => ['monitor', 'monitor/*'],

    // Keys whose values are masked in excerpts / error messages.
    'mask_keys' => ['password', 'passwd', 'pwd', 'token', 'access_token', 'refresh_token', 'api_key', 'apikey', 'key',
                    'secret', 'authorization', 'auth', 'otp', 'pin', 'email', 'mobile', 'phone', 'contact', 'aadhaar', 'pan'],

    /*
    | Dashboard APIs: every call the dashboard page (admin/dashboard.blade.php) makes.
    | Internal: route URI pattern. External: host + path. Shown with "No calls yet" until called.
    */
    'dashboard_apis' => [
        ['GET', 'dashboard'],
        ['GET', 'api/dashboard/stats'],
        ['GET', 'api/nms/strip-summary'],
        ['GET', 'api/sack/region-summary'],
        ['GET', 'frs-logs'],
        ['GET', 'fns-alerts/fire'],
        ['GET', 'fns-alerts/smoke'],
        ['GET', 'fns-alerts/rodent'],
        ['GET', 'sack-count'],
        ['GET', 'alert-management/bell'],
        ['GET', 'co2ph3master.agiletech.net.in/api/master-alert-summary/dashboard'],
        ['GET', 'co2ph3master.ajeevi.in/api/summary'],
        ['GET', 'co2ph3master.ajeevi.in/api/master-alerts'],
        ['GET', 'new.cwcnewcctv.in/api/v1/cameras/by-region-grouped'],
        ['GET', 'new.cwcnewcctv.in/api/v1/cameras/by-warehouse-grouped'],
        ['GET', 'nms.cwcnewcctv.in/api/nms/v1/regions'],
        // Warehouse-wise APIs (Sanctum token)
        ['GET', 'api/open-alerts'],
        ['GET', 'api/sensor-alerts'],
        ['GET', 'api/sensor-devices'],
        ['GET', 'api/camera-alerts'],
        ['GET', 'api/devices'],
        // SMS gateway
        ['GET', 'api.leewayapi.in/xml-transconnect-api'],
    ],

    // A 404 here is expected, not an error: the primary NMS (cwcnms.in:82) does not have every
    // warehouse, and the page then reads it from nms.cwcnewcctv.in. Such 404s are not logged.
    // (The same pattern is in public/js/api-monitor.js for calls made from the browser.)
    'expected_404' => [
        '#^cwcnms\.in(:\d+)?/api/nms/v1/warehouses/[^/]+$#i',
    ],

    // Need query parameters (e.g. a warehouse), so a plain call from the monitor page only gives 422.
    'not_callable' => [
        'new.cwcnewcctv.in/api/v1/cameras/search/warehouse',
    ],

    /*
    | Third-party services. `hosts` identifies the service; `rules` decide "Bad response"
    | for an HTTP 2xx answer:
    |   not_empty        body must not be empty
    |   json             body must be valid JSON
    |   success_false    a top-level success / status field that is false / "error" / "fail" is bad
    |   error_field      a non-empty top-level "error" / "errors" field is bad
    |   required         top-level fields that must exist (any of the listed paths per endpoint)
    | `endpoints` (path prefix => extra rules) override per endpoint.
    */
    'services' => [
        'cctv' => [
            'label' => 'CCTV Camera API',
            'hosts' => ['new.cwcnewcctv.in'],
            'rules' => ['not_empty' => true, 'json' => true, 'success_false' => true, 'error_field' => true],
            'endpoints' => [
                '/api/v1/cameras/summary' => ['required' => ['data']],
            ],
        ],
        'nms' => [
            'label' => 'NMS',
            'hosts' => ['nms.cwcnewcctv.in', 'cwcnms.in'],
            'rules' => ['not_empty' => true, 'json' => true, 'success_false' => true, 'error_field' => true],
            'endpoints' => [
                '/api/nms/v1/alerts/offline' => ['required' => ['data']],
            ],
        ],
        'co2ph3' => [
            'label' => 'CO2 / PH3 Master',
            'hosts' => ['co2ph3master.agiletech.net.in', 'co2ph3master.ajeevi.in'],
            'rules' => ['not_empty' => true, 'json' => true, 'success_false' => true, 'error_field' => true],
            'endpoints' => [
                '/api/master-alert-summary/dashboard' => ['required' => ['locationWise']],
            ],
        ],
        'frs' => [
            'label' => 'FRS / Sack Counting',
            'hosts' => ['frsbag.cwcnewiot.in'],
            'rules' => ['not_empty' => true, 'json' => true, 'success_false' => true, 'error_field' => true],
        ],
        'lynkit' => [
            'label' => 'Lynkit',
            'hosts' => ['cwcunified.lynkit.in', 'cwc.lynkid.io', 'cwc.lynktrac.io'],
            'rules' => ['not_empty' => true, 'json' => true, 'success_false' => true, 'error_field' => true],
        ],
        'cctv_portal' => [
            'label' => 'CCTV Portal',
            'hosts' => ['cwcnewiot.in'],
            'rules' => ['not_empty' => true],
        ],
        'sms' => [
            'label' => 'Leeway SMS',
            'hosts' => ['api.leewayapi.in'],
            // XML / text answer, so no JSON rules.
            'rules' => ['not_empty' => true],
        ],
    ],

    // Unknown hosts: only "empty body" counts as bad.
    'default_rules' => ['not_empty' => true],
];
