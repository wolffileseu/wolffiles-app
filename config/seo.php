<?php

return [
    // Nachweis für Google Search Console und Bing Webmaster Tools: nur der Wert aus content="…", leer = nichts wird ausgegeben
    'google_verification' => env('GOOGLE_SITE_VERIFICATION'),
    'bing_verification' => env('BING_SITE_VERIFICATION'),

    // IndexNow (Bing, Yandex u. a.): eigener Schlüssel aus 8 bis 128 Zeichen a-z, A-Z, 0-9 und -; leer = aus
    'indexnow_key' => env('INDEXNOW_KEY'),
];
