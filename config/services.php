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

    'google' => [
        'calendar_id' => env('GOOGLE_CALENDAR_ID'),
        'calendar_api_key' => env('GOOGLE_CALENDAR_API_KEY'),
        'calendar_json' => env('GOOGLE_CALENDAR_JSON'),
        'calendar_client_id' => env('GOOGLE_CALENDAR_CLIENT_ID'),
        'calendar_client_secret' => env('GOOGLE_CALENDAR_CLIENT_SECRET'),
        'calendar_redirect_uri' => env('GOOGLE_CALENDAR_REDIRECT_URI'),
        'calendar_ca_bundle' => env('GOOGLE_CALENDAR_CA_BUNDLE'),
    ],

    'toyyibpay' => [
        'secret_key' => env('TOYYIBPAY_SECRET_KEY'),
        'category_code' => env('TOYYIBPAY_CATEGORY_CODE'),
        'env' => env('TOYYIBPAY_ENV', 'sandbox'), // sandbox or production
    ],

];
