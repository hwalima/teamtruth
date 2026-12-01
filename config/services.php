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

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    // Omniflex bulk SMS (Zimbabwe) for banking alerts. The key lives only in .env.
    'omniflex' => [
        'key' => env('OMNIFLEX_API_KEY'),
        'url' => env('OMNIFLEX_URL', 'https://omniflex.co.zw/api'),
        'sender_id' => env('OMNIFLEX_SENDER_ID'),
        // Shown once when the webhook is registered in Omniflex (Settings → Webhooks).
        'webhook_secret' => env('OMNIFLEX_WEBHOOK_SECRET'),
        'ai_wording' => (bool) env('OMNIFLEX_AI_WORDING', true),
    ],

];
