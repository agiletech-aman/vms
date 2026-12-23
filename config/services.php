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


'leeway_sms' => [
    'url'        => env('LEEWAY_SMS_URL', 'https://api.leewayapi.in/xml-transconnect-api'),
    'username'   => env('LEEWAY_SMS_USERNAME'),
    'password'   => env('LEEWAY_SMS_PASSWORD'),
    'senderid'   => env('LEEWAY_SMS_SENDERID'),
    'peid'       => env('LEEWAY_SMS_PEID'),
    'contentid'  => env('LEEWAY_SMS_CONTENTID'),
    'tm_id'      => env('LEEWAY_SMS_TMID'),
    // DLT Content / Template ID per SMS type (falls back to LEEWAY_SMS_CONTENTID).
    'templates'  => [
        'unknown_face' => env('SMS_TEMPLATE_UNKNOWN_FACE'),
        'frs_report'   => env('SMS_TEMPLATE_FRS_REPORT'),
        'test'         => env('SMS_TEMPLATE_TEST'),
        'camera_alert'   => env('SMS_TEMPLATE_CAMERA_ALERT'),
        'device_offline' => env('SMS_TEMPLATE_DEVICE_OFFLINE'),
    ],
    // Automatic FRS / unknown face SMS (test and manual SMS always work).
    'alerts_enabled' => env('SMS_ALERTS_ENABLED', false),
    'max_length'     => 160,
    // Unknown face instant SMS only in this window (IST); it may run overnight (from > to).
    'unknown_face_from' => env('SMS_UNKNOWN_FACE_FROM', '19:00'),
    'unknown_face_to'   => env('SMS_UNKNOWN_FACE_TO', '09:00'),
],

];
