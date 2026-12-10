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

    'monnify' => [
        'base_url' => env('MONNIFY_BASE_URL', 'https://sandbox.monnify.com'),
        'api_key' => env('MONNIFY_API_KEY'),
        'secret_key' => env('MONNIFY_SECRET_KEY'),
        'contract_code' => env('MONNIFY_CONTRACT_CODE'),
        // Comma-separated list; empty means no IP restriction on the webhook.
        'webhook_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('MONNIFY_WEBHOOK_IPS', ''))))),
        // Monnify only signs notifications in production, not sandbox.
        'verify_signature' => (bool) env('MONNIFY_VERIFY_SIGNATURE', env('APP_ENV') === 'production'),
        // Added to the fee at checkout. Set to Monnify's agreed rate.
        'charge_percent' => (float) env('MONNIFY_CHARGE_PERCENT', 1.5),
        'charge_cap_kobo' => (int) env('MONNIFY_CHARGE_CAP_KOBO', 200_000),
        // Turn on once every settlement account is registered.
        'split_enabled' => (bool) env('MONNIFY_SPLIT_ENABLED', false),
        // Sub-account that receives the checkout charge and bears Monnify's fee,
        // so nothing is left in the main (merchant) account.
        'charges_sub_account' => env('MONNIFY_CHARGES_SUB_ACCOUNT'),
    ],

];
