<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'telnyx' => [
        'key' => env('TELNYX_API_KEY'),
        'sms_from' => env('TELNYX_SMS_FROM'),
        'email_from' => env('TELNYX_EMAIL_FROM'),
        'household_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('TELNYX_REMINDER_HOUSEHOLD_IDS', ''))))),
    ],

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Sign in with Apple: comma-separated bundle IDs (iPhone/Mac app) and service IDs allowed as the token audience.
    'apple' => [
        'client_ids' => array_values(array_filter(array_map('trim', explode(',', (string) env('APPLE_CLIENT_IDS', ''))))),
    ],

    // The private Alexa skill. skill_ids (comma-separated) limits requests to your own skill; ca_file is only for tests.
    'alexa' => [
        'skill_ids' => array_values(array_filter(array_map('trim', explode(',', (string) env('ALEXA_SKILL_IDS', ''))))),
        'ca_file' => env('ALEXA_CA_FILE'),
    ],

];
