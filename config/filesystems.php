<?php

return [
    'default' => env('FILESYSTEM_DISK', 'local'),

    'disks' => [
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
        ],

        // Anhänge privater Nachrichten: ohne URL, ohne "serve", außerhalb von public/ und storage/app/public.
        // Gruppenrechte, damit Webserver und Warteschlange (Virenprüfung, Löschen) dieselben Dateien bearbeiten können.
        'pm' => [
            'driver' => 'local',
            'root' => storage_path('app/pm-attachments'),
            'visibility' => 'private',
            'directory_visibility' => 'private',
            'permissions' => ['file' => ['private' => 0660], 'dir' => ['private' => 0770]],
            'serve' => false,
            'throw' => true,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL') . '/storage',
            'visibility' => 'public',
            'throw' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('S3_ACCESS_KEY_ID'),
            'secret' => env('S3_SECRET_ACCESS_KEY'),
            'region' => env('S3_DEFAULT_REGION', 'eu-central'),
            'bucket' => env('S3_BUCKET'),
            'url' => env('S3_URL'),
            'endpoint' => env('S3_ENDPOINT'),
            'use_path_style_endpoint' => env('S3_USE_PATH_STYLE_ENDPOINT', true),
            'throw' => false,
        ],
    ],

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],
];
