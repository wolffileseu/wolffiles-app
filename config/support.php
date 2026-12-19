<?php

return [

    'discord' => [
        'bot_token'          => env('DISCORD_BOT_TOKEN'),
        'guild_id'           => env('DISCORD_GUILD_ID'),
        'alert_channel_id'   => env('DISCORD_SUPPORT_ALERT_CHANNEL_ID'),
        'api_base'           => 'https://discord.com/api/v10',
        // 60 | 1440 | 4320 | 10080 Minuten -- Discord erlaubt nur diese Werte
        'auto_archive'       => 10080,
        'embed_color'        => 0xE8590C,
    ],

    // Geteiltes Secret fuer eingehende Bot-Requests (HMAC ueber timestamp.body)
    'bot_secret'      => env('SUPPORT_BOT_SECRET'),
    'signature_ttl'   => 300,

    'email_domain'    => env('SUPPORT_EMAIL_DOMAIN', 'wolffiles.eu'),

    // Queue fuer alle Support-Jobs. Muss von einem laufenden Worker
    // konsumiert werden -- siehe systemd wolffiles-worker-*.
    'queue' => env('SUPPORT_QUEUE', 'tracker-low'),

    // Max. offene Tickets pro Absender
    'max_open_tickets' => 3,

];
