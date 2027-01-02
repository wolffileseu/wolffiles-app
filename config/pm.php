<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Retention
    |--------------------------------------------------------------------------
    | Days after which message bodies and attachments are purged.
    | Metadata (sender, timestamps) is kept longer for abuse pattern detection.
    */
    "retention_body_days"     => env("PM_RETENTION_BODY_DAYS", 180),
    "retention_metadata_days" => env("PM_RETENTION_META_DAYS", 730),

    /*
    |--------------------------------------------------------------------------
    | Conversation limits
    |--------------------------------------------------------------------------
    */
    "max_participants_group"  => 10,
    "max_subject_length"      => 200,

    /*
    |--------------------------------------------------------------------------
    | Message limits
    |--------------------------------------------------------------------------
    */
    "max_body_length"         => 10_000,
    "edit_window_minutes"     => env("PM_EDIT_WINDOW_MINUTES", 15),

    /*
    |--------------------------------------------------------------------------
    | Rate limits per role
    |--------------------------------------------------------------------------
    | Per-user thresholds. Lower of hourly/daily applies.
    | Roles checked in order; first matching role wins.
    */
    "rate_limits" => [
        "default" => [
            "new_conversation" => ["hour" => 5,   "day" => 20],
            "send_message"     => ["hour" => 30,  "day" => 200],
        ],
        "moderator" => [
            "new_conversation" => ["hour" => 30,  "day" => 200],
            "send_message"     => ["hour" => 200, "day" => 1000],
        ],
        "admin" => [
            "new_conversation" => ["hour" => 100, "day" => 500],
            "send_message"     => ["hour" => 500, "day" => 2000],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Notifications
    |--------------------------------------------------------------------------
    */
    "notification_throttle_default_minutes" => 15,

    /*
    |--------------------------------------------------------------------------
    | Anhänge
    |--------------------------------------------------------------------------
    | Der Webserver nimmt 64 MB je Datei und 128 MB je Anfrage an (public/.user.ini):
    | die Grenzen hier müssen darunter bleiben. Cloudflare lässt höchstens 100 MB je Anfrage durch.
    | Die Platte "pm" liegt auf dem Server selbst. Nie "s3" eintragen: der Bucket ist öffentlich.
    */
    "attachment_disk"            => "pm",
    "max_attachments_per_msg"    => 10,
    "max_attachment_size_mb"     => 60,
    "max_attachments_total_mb"   => 95,
    "attachment_storage_user_mb" => 1024,

    // Endungen nach Gruppen. Jede braucht eine Inhaltsprüfung in App\Support\PmFileType.
    // Nie html, svg, php, js oder Programme.
    "attachment_types" => [
        "images"    => ["jpg", "jpeg", "png", "gif", "webp", "bmp"],
        "documents" => ["pdf", "txt", "log", "cfg", "csv", "rtf", "doc", "docx", "xls", "xlsx", "ppt", "pptx", "odt", "ods", "odp"],
        "archives"  => ["pk3", "zip", "7z", "rar"],
        "game"      => ["dm_82", "dm_83", "dm_84", "way", "gm", "lua", "map", "script", "shader", "arena", "bsp", "tga", "wav", "ogg"],
    ],

    // Vorschau im Browser: nur echte Rasterbilder bis zu dieser Größe
    "preview_max_mb"         => 15,
    "preview_max_megapixels" => 40,

];
