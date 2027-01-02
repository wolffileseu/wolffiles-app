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
'discord' => [
        'hosting_webhook_url' => env('DISCORD_HOSTING_WEBHOOK_URL'),
    'client_id' => env('DISCORD_CLIENT_ID'),
    'client_secret' => env('DISCORD_CLIENT_SECRET'),
    'redirect' => env('DISCORD_REDIRECT_URI'),
    'webhook_url' => env('DISCORD_WEBHOOK_URL'),
        'flag_webhook_url' => env('DISCORD_FLAG_WEBHOOK_URL'),
],


    'pterodactyl' => [
        'url' => env('PTERODACTYL_URL', ''),
        'api_key' => env('PTERODACTYL_API_KEY', ''),
        'client_key' => env('PTERODACTYL_CLIENT_KEY', ''),
        'node_id' => env('PTERODACTYL_NODE_ID', 1),
        'eggs' => [
            'et' => env('PTERODACTYL_EGG_ET', 1),
            'etl' => env('PTERODACTYL_EGG_ETL', 2),
            'rtcw' => env('PTERODACTYL_EGG_RTCW', 3),
        ],
        'images' => [
            'et' => env('PTERODACTYL_IMAGE_ET', 'ghcr.io/parkervcp/yolks:debian'),
            'etl' => env('PTERODACTYL_IMAGE_ETL', 'ghcr.io/parkervcp/yolks:debian'),
            'rtcw' => env('PTERODACTYL_IMAGE_RTCW', 'ghcr.io/parkervcp/yolks:debian'),
        ],
    ],

    // YouTube Data API v3 für youtube:sync; ohne Schlüssel bleibt der Abgleich aus
    'youtube' => [
        'key' => env('YOUTUBE_API_KEY'),
        'channel' => env('YOUTUBE_CHANNEL_ID', 'UCmX3e0Jd2afnQIg4i-zDKpQ'),
    ],

    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN', ''),
        'chat_id' => env('TELEGRAM_CHAT_ID', ''),
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET', ''),
        'inline' => env('TELEGRAM_INLINE', false), // erst nach /setinline bei @BotFather
        'enabled' => env('TELEGRAM_ENABLED', true),
        'events' => explode(',', env('TELEGRAM_EVENTS', 'file_uploaded,file_approved,comment_posted,donation,user_registered,contact_form,server_order,news_posted,map_of_week,report')),
    ],

    'clamav' => [
        'enabled' => env('CLAMAV_ENABLED', true),
    ],

    'omnibot' => [
        'github_repo' => env('GITHUB_REPO', 'wolffileseu/omnibot-waypoints'),
        'github_token' => env('GITHUB_TOKEN', ''),
        'clone_url' => null, // nur für Tests: anderes Repository zum Lesen
    ],


    // Wayback-API: SHA-256-Hash des Tokens, leer = aus
    'wayback_api' => [
        'token_hash' => env('WAYBACK_API_TOKEN_HASH', ''),
    ],

    'mistral' => [
        'key' => env('MISTRAL_API_KEY'),
    ],

    'qdrant' => [
        'url' => env('QDRANT_URL', 'http://localhost:6333'),
    ],
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
    ],
    // Spam-Prüfung bei Registrierung und für bestehende Profile (stopforumspam.com)
    'stopforumspam' => [
        'enabled' => env('STOPFORUMSPAM_ENABLED', true),
        // Konfidenz 0–100, ab der eine Registrierung abgelehnt bzw. ein Profil markiert wird
        'threshold' => env('STOPFORUMSPAM_THRESHOLD', 50),
    ],
];
