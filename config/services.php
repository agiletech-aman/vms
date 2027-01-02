<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'cavisson' => [
    'base' => env('CAVISSON_BASE', 'http://cwcnms.in'),
    'sid'  => env('CAVISSON_SID', 'cwc'),
],

'sso' => ['secret' => env('SSO_SHARED_SECRET')],

// X-API-Key for POST /api/dashboard-link
'dashboard_link' => ['key' => env('DASHBOARD_LINK_KEY')],


'leeway_sms' => [
    'url'        => env('LEEWAY_SMS_URL', 'https://api.leewayapi.in/xml-transconnect-api'),
    'username'   => env('LEEWAY_SMS_USERNAME'),
    'password'   => env('LEEWAY_SMS_PASSWORD'),
    'senderid'   => env('LEEWAY_SMS_SENDERID'),
    'peid'       => env('LEEWAY_SMS_PEID'),
    // Approved DLT templates (text in SmsSender); the id is picked from the SMS text.
    'template_ids' => [
        'device'    => env('SMS_TEMPLATE_DEVICE') ?: '1777179802156197358',    // CWC Device Offline
        'detection' => env('SMS_TEMPLATE_DETECTION') ?: '1777179811064875284', // CWC Detection Alert
    ],
    // Used only when a text matches neither template.
    'contentid'  => env('LEEWAY_SMS_CONTENTID') ?: '1777179802156197358',
    'tm_id'      => env('LEEWAY_SMS_TMID'),
    'max_length'     => 160,
],

];
