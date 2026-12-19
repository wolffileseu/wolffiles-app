<?php

declare(strict_types=1);

use App\Console\Web\Commands;

return [

    'version' => '6.22',

    'domain' => env('CONSOLE_DOMAIN', 'console.wolffiles.eu'),

    'site_url' => env('APP_URL', 'https://wolffiles.eu'),

    'download_base' => env('CONSOLE_DOWNLOAD_BASE', 'https://dl.wolffiles.eu'),

    /*
     | Commands, in the order they appear in help. Add a class here and it is
     | live on the next config:cache — no frontend deploy needed.
     */
    'commands' => [
        // Archive
        Commands\DirCommand::class,
        Commands\CdCommand::class,
        Commands\TypeCommand::class,
        Commands\GetCommand::class,
        Commands\FindCommand::class,

        // Live tracker
        Commands\ServersCommand::class,
        Commands\ConnectCommand::class,
        Commands\PlayerCommand::class,
        Commands\TopCommand::class,
        Commands\MapCommand::class,

        // System
        Commands\HelpCommand::class,
        Commands\WhoamiCommand::class,
        Commands\MsdCommand::class,
        Commands\VerCommand::class,
        Commands\DateCommand::class,
        Commands\TimeCommand::class,
        Commands\EchoCommand::class,

        // Admin
        Commands\SudoCommand::class,
    ],

    'fallback' => env('CONSOLE_FALLBACK_CLASS'),

    'rate_limit' => (int) env('CONSOLE_RATE_LIMIT', 40),

    'cache_ttl' => (int) env('CONSOLE_CACHE_TTL', 60),

    'log_channel' => env('CONSOLE_LOG_CHANNEL', 'stack'),

    'user_model' => \App\Models\User::class,

    /*
    |--------------------------------------------------------------------------
    | The machine, as the BIOS screen reports it
    |--------------------------------------------------------------------------
    | Plesk's open_basedir normally hides /proc from PHP-FPM, so these values
    | are what the console falls back to. Anything it can read live from /proc
    | overrides them, so widening open_basedir makes this block redundant
    | without breaking anything.
    */
    'machine' => [
        'host' => env('CONSOLE_HOST', 'wolffiles.eu'),
        'cpu' => env('CONSOLE_CPU', 'Intel Core i7-8700 @ 3.20GHz'),
        'cores' => (int) env('CONSOLE_CORES', 6),
        'threads' => (int) env('CONSOLE_THREADS', 12),
        'mhz' => (int) env('CONSOLE_MHZ', 3200),
        'memory_gb' => (float) env('CONSOLE_MEMORY_GB', 125.2),
        'os' => env('CONSOLE_OS', 'AlmaLinux 9.8 (Olive Jaguar)'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Archive mapping
    |--------------------------------------------------------------------------
    | Matched to the real wolffiles schema. "filters" are plain equality
    | conditions; "not_null" and "null" list columns checked for presence.
    */
    'archive' => [
        'max_rows' => 300,

        'categories' => [
            'table' => 'categories',
            'key' => 'id',
            'name' => 'name',
            'parent' => 'parent_id',
            'date' => 'updated_at',
            'order' => 'sort_order',
            'filters' => [
                'is_active' => 1,
                'is_visible' => 1,
            ],
        ],

        'files' => [
            'table' => 'files',
            'key' => 'id',
            // file_name carries the real filename incl. extension, which is
            // what a DIR listing should show. Falls back to title if empty.
            'name' => 'file_name',
            'title' => 'title',
            'slug' => 'slug',
            'size' => 'file_size',
            'date' => 'published_at',
            'category' => 'category_id',
            'path' => 'file_path',
            'readme' => 'readme_content',
            'order' => 'file_name',
            'filters' => [],
            'not_null' => ['published_at'],
            'null' => ['deleted_at'],
        ],

        /*
         | Where GET points. "page" links to the file page on the main site,
         | which always works. "direct" builds download_base + file_path,
         | which only makes sense if that mirrors your storage layout.
         */
        'download_mode' => env('CONSOLE_DOWNLOAD_MODE', 'page'),
        'page_path' => '/files/',
    ],

    /*
    |--------------------------------------------------------------------------
    | Tracker
    |--------------------------------------------------------------------------
    | "db" reads tracker_servers directly. "api" reuses the endpoints the
    | Discord bot already calls.
    */
    'tracker' => [
        'mode' => env('CONSOLE_TRACKER_MODE', 'db'),
        'base_url' => env('CONSOLE_TRACKER_URL', env('APP_URL', 'https://wolffiles.eu')),
        'timeout' => 4,
        'cache_ttl' => 20,

        'servers' => [
            'table' => 'tracker_servers',
            'name' => 'hostname_clean',
            'name_fallback' => 'hostname',
            'ip' => 'ip',
            'port' => 'port',
            'map' => 'current_map',
            'players' => 'current_players',
            'max' => 'max_players',
            'bots' => 'bot_count',
            'mod' => 'mod_name',
            'game' => 'game_id',
            'online' => 'is_online',
            'ping' => 'latency_ms',
            'country' => 'country_code',
            'limit' => 40,
        ],

        /*
         | tracker_games holds one row per engine revision. The console needs
         | two things from it: a short label for the listing (ET 2.60b, ETL,
         | RtCW 1.33) and a family so "servers et" and "servers rtcw" filter
         | the way a person expects. The family is derived from the slug.
         */
        'games' => [
            'table' => 'tracker_games',
            'key' => 'id',
            'label' => 'short_name',
            'family_source' => 'slug',
            'families' => [
                'rtcw' => 'RTCW',
                'et' => 'ET',
            ],
            'default_family' => 'ET',
        ],

        'players' => [
            'table' => 'tracker_players',
            'key' => 'id',
            'name' => 'name_clean',
            'name_raw' => 'name',
            'display' => 'display_name',
            'elo' => 'elo_rating',
            'elo_peak' => 'elo_peak',
            'kills' => 'total_kills',
            'deaths' => 'total_deaths',
            'minutes' => 'total_play_time_minutes',
            'xp' => 'total_xp',
            'level' => 'level',
            'country' => 'country_code',
            'last_seen' => 'last_seen_at',
            'sessions' => 'total_sessions',
            'verified' => 'is_verified',
            'bot' => 'is_bot',
            'elo_games' => 'elo_games',
        ],

        /*
         | Minimum activity before a player shows up on the board.
         | Raise these if the leaderboard still looks noisy.
         */
        'top' => [
            'min_elo_games' => (int) env('CONSOLE_TOP_MIN_GAMES', 20),
            'min_minutes' => (int) env('CONSOLE_TOP_MIN_MINUTES', 600),
        ],

        'rankings' => [
            'table' => 'tracker_player_rankings_30d',
            'player' => 'player_id',
            'rank' => 'rank',
            'family' => 'game_family',
            'elo' => 'elo_rating',
            'minutes' => 'playtime_minutes_30d',
            'kills' => 'kills_30d',
            'deaths' => 'deaths_30d',
            'xp' => 'xp_30d',
        ],

        'weapons' => [
            'table' => 'tracker_player_weapon_stats',
            'player' => 'player_id',
            'bit' => 'weapon_bit',
            'hits' => 'total_hits',
            'shots' => 'total_atts',
            'kills' => 'total_kills',
            'deaths' => 'total_deaths',
            'headshots' => 'total_headshots',
            'accuracy_bp' => 'accuracy_bp',

            /*
             | weapon_bit to name. This is the ET: Legacy WS_ enum order.
             | Check it against your own WeaponStatsParser and correct any
             | entry that differs — only this list needs changing.
             */
            'names' => [
                0 => 'Knife',        1 => 'K-Bar',        2 => 'Luger',
                3 => 'Colt',         4 => 'MP40',         5 => 'Thompson',
                6 => 'Sten',         7 => 'FG42',         8 => 'Panzerfaust',
                9 => 'Bazooka',     10 => 'Flamethrower', 11 => 'Grenade',
                12 => 'Mortar',     13 => 'Granatwerfer', 14 => 'Dynamite',
                15 => 'Airstrike',  16 => 'Artillery',    17 => 'Satchel',
                18 => 'Rifle nade', 19 => 'Landmine',     20 => 'MG42',
                21 => 'Browning',   22 => 'Carbine',      23 => 'Kar98',
                24 => 'Garand',     25 => 'K43',          26 => 'MP34',
                27 => 'Syringe',
            ],
        ],

        'maps' => [
            'table' => 'tracker_maps',
            'name' => 'name_clean',
            'name_raw' => 'name',
            'servers' => 'total_servers',
            'minutes' => 'total_time_played_minutes',
            'players' => 'total_unique_players',
            'sessions' => 'total_sessions',
            'peak' => 'peak_concurrent_players',
            'last_seen' => 'last_seen_at',
            'screenshot' => 'screenshot_path',
        ],
    ],

    'queues' => ['tracker', 'tracker-high', 'tracker-low', 'default'],

    /*
     | Paths for "sudo disk". PHP-FPM can only measure what open_basedir
     | allows, so these stay inside the vhost. Absolute paths outside it are
     | reported as unreadable rather than silently skipped.
     */
    'disks' => [
        '/var/www/vhosts/wolffiles.eu',
        '/var/www/vhosts/wolffiles.eu/httpdocs/wolffiles-app/storage',
    ],

    /*
     | Bare words that are really subcommands. Typing one alone gets a hint
     | instead of being handed to the assistant.
     */
    'subcommands' => [
        'queue' => 'sudo',
        'cache' => 'sudo',
        'disk' => 'sudo',
        'user' => 'sudo',
    ],

];
