<?php
use App\Http\Controllers\Api\AuthApiController;
use App\Http\Controllers\Api\FileUploadApiController;
use App\Http\Controllers\Api\FileApiController;
use Illuminate\Support\Facades\Route;

// Beschrieben ist die API in resources/docs/api.php (Seite /api-docs und /api/v1/openapi.json). Dort steht auch,
// wie lange eine Antwort gespeichert wird (api.cache). tests/Feature/ApiDocsTest.php vergleicht das mit den Routen hier.
// Das dritte Wort bei throttle trennt die Zähler: ohne es zählt jede Abfrage auch gegen das Limit der Anmeldung.

// Eigene Uploads: vor /files/{file}, sonst sucht das nach einer Datei namens "my"
Route::get('/v1/files/my', [FileUploadApiController::class, 'myFiles'])
    ->middleware(['auth:sanctum', 'throttle:120,1,account'])->name('api.files.my');

// Public API (for Discord bot etc.)
Route::prefix('v1')->middleware(['throttle:1200,1,api', 'api.cache'])->group(function () {
    Route::get('/openapi.json', fn () => response()->json(\App\Support\ApiDocs::openApi(), 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
        ->name('api.openapi');
    Route::get('/files', [FileApiController::class, 'index'])->middleware('throttle:120,1,search');
    Route::get('/files/search', [FileApiController::class, 'search'])->middleware('throttle:120,1,search');
    Route::get('/files/latest', [FileApiController::class, 'latest']);
    Route::get('/files/random', [FileApiController::class, 'random']);
    Route::get('/files/top', [FileApiController::class, 'top']);
    Route::get('/files/trending', [FileApiController::class, 'trending']);
    Route::get('/files/featured', [FileApiController::class, 'featured']);
    Route::get('/bots/{mapName}', [\App\Http\Controllers\Api\BotApiController::class, 'index'])->where('mapName', '[A-Za-z0-9_\-\.\(\)\[\]]+')
        ->middleware('throttle:120,1,waypoints'); // durchsucht alle Dateilisten, rund 0,6 s je Map
    Route::get('/files/by-map/{mapName}', [FileApiController::class, 'byMap'])->where('mapName', '[A-Za-z0-9_\-\.\(\)\[\]]+');
    Route::get('/files/{file}', [FileApiController::class, 'show']);
    Route::get('/stats', [FileApiController::class, 'stats']);
    Route::get('/wiki/search', [FileApiController::class, 'wikiSearch'])->middleware('throttle:120,1,search');
    Route::get('/tutorials/search', [FileApiController::class, 'tutorialSearch'])->middleware('throttle:120,1,search');

    // Kategorien (öffentlich)
    Route::get('/categories', [\App\Http\Controllers\Api\CategoryApiController::class, 'index'])
        ->name('api.categories.index');

    // Uploader Tree (Game → Categories für Wolffiles Uploader Desktop App)
    Route::get('/uploader/tree', [\App\Http\Controllers\Api\UploaderTreeController::class, 'tree'])
        ->name('api.uploader.tree');
});


Route::get('/v1/bots/{mapName}/download', [\App\Http\Controllers\Api\BotApiController::class, 'download'])
    ->where('mapName', '[A-Za-z0-9_\-\.\(\)\[\]]+')->middleware('throttle:30,1,bots');

// Wayback-Archiv lesen (Wissensserver), nur mit Token
Route::prefix('v1/wayback')->middleware(['throttle:600,1,wayback', \App\Http\Middleware\WaybackApiToken::class])->group(function () {
    Route::get('/sites', [\App\Http\Controllers\Api\WaybackApiController::class, 'sites']);
    Route::get('/sites/{site}/pages', [\App\Http\Controllers\Api\WaybackApiController::class, 'pages'])->where('site', '[0-9]{1,18}');
    Route::get('/pages/{page}', [\App\Http\Controllers\Api\WaybackApiController::class, 'content'])->where('page', '[0-9]{1,18}');
});

Route::post('/heatmap', [\App\Http\Controllers\Api\HeatmapController::class, 'store'])->middleware('throttle:60,1,heatmap');

Route::get('/heatmap-data', function (\Illuminate\Http\Request $request) {
    $path = $request->get('path', '/');
    $period = (int)$request->get('period', 7);

    // Validate inputs
    if (!is_string($path) || strlen($path) > 500) {
        return response()->json(['error' => 'Invalid path'], 400);
    }
    $period = max(1, min($period, 90));
	
    $start = now()->subDays($period)->toDateString();

    return \Illuminate\Support\Facades\DB::table('heatmap_clicks')
        ->selectRaw('x_percent as x, ROUND(y_px / 20) * 20 as y, COUNT(*) as v')
        ->where('created_at', '>=', $start)
        ->where('path', $path)
        ->groupByRaw('ROUND(x_percent, 0), ROUND(y_px / 20) * 20')
        ->orderByDesc('v')
        ->limit(500)
        ->get();
})->middleware('throttle:30,1,heatmap-data');


// ── AUTH (öffentlich) ─────────────────────────────────────────
Route::prefix('v1')->group(function () {

    Route::post('/auth/login', [AuthApiController::class, 'login'])
        ->middleware('throttle:10,1,login')
        ->name('api.auth.login');

    Route::post('/auth/register', [AuthApiController::class, 'register'])
        ->middleware('throttle:5,1,register')
        ->name('api.auth.register');

    // ── AUTH (eingeloggt) ─────────────────────────────────────
    Route::middleware(['auth:sanctum', 'throttle:120,1,account'])->group(function () {

        Route::get('/auth/me', [AuthApiController::class, 'me'])
            ->name('api.auth.me');

        Route::post('/auth/logout', [AuthApiController::class, 'logout'])
            ->name('api.auth.logout');

        // Upload
        Route::post('/files', [FileUploadApiController::class, 'store'])
            ->middleware('throttle:30,1,upload')
            ->name('api.files.store');

        // Multipart upload API for the desktop uploader and other Sanctum clients.
        // Mirrors /upload-api/* (which uses session auth for the web frontend).
        Route::prefix('upload-api')->name('api.upload.')->withoutMiddleware('throttle:120,1,account')->middleware('throttle:1200,1,parts')->group(function () {
            Route::post('/init',     [\App\Http\Controllers\MultipartUploadController::class, 'init'])->name('init');
            Route::post('/sign',     [\App\Http\Controllers\MultipartUploadController::class, 'sign'])->name('sign');
            Route::post('/complete', [\App\Http\Controllers\MultipartUploadController::class, 'complete'])->name('complete');
            Route::post('/abort',    [\App\Http\Controllers\MultipartUploadController::class, 'abort'])->name('abort');
        });
    });

});


// Telegram Bot Webhook
Route::post('/telegram/webhook', [\App\Http\Controllers\Api\TelegramWebhookController::class, 'handle']);

// Clan Tool - Version Check (public)
Route::get("/v1/clan/version", [\App\Http\Controllers\Api\V1\ClanController::class, "version"])->middleware('throttle:1200,1,api');

// Clan Tool - Authenticated Routes
Route::middleware(['throttle:60,1,clan', \App\Http\Middleware\ValidateClanApiKey::class])
    ->prefix("v1/clan")
    ->group(function () {
        Route::get("/me",             [\App\Http\Controllers\Api\V1\ClanController::class, "me"]);
        Route::post("/news",          [\App\Http\Controllers\Api\V1\ClanController::class, "postNews"]);
        Route::post("/event",         [\App\Http\Controllers\Api\V1\ClanController::class, "postEvent"]);
        Route::post("/match",         [\App\Http\Controllers\Api\V1\ClanController::class, "postMatch"]);
        Route::post("/recruitment",   [\App\Http\Controllers\Api\V1\ClanController::class, "postRecruitment"]);
    });

// Tracker API (public)
// Spieler, Server, Matches und Clans haben Nummern: alles andere ist 404, kein Fehler im Code
Route::prefix('v1/tracker')->middleware(['throttle:1200,1,api', 'api.cache'])->where(['id' => '[0-9]{1,18}'])->group(function () {
    Route::get('/servers',         [\App\Http\Controllers\Frontend\TrackerController::class, 'apiServers'])->name('tracker.api.servers');
    Route::get('/servers/top',     [\App\Http\Controllers\Frontend\TrackerController::class, 'apiTopServers'])->name('tracker.api.top-servers');
    Route::get('/stats',           [\App\Http\Controllers\Frontend\TrackerController::class, 'apiStats'])->name('tracker.api.stats');
    Route::get('/online',          [\App\Http\Controllers\Frontend\TrackerController::class, 'apiOnline'])->name('tracker.api.online');

    // --- Tracker API Phase 1: player combat depth (read-only) ---
    Route::get('/players/{id}/weapons',     [\App\Http\Controllers\Api\V1\Tracker\PlayerStatsController::class, 'weapons'])->name('tracker.api.player-weapons');
    Route::get('/players/{id}/stats',       [\App\Http\Controllers\Api\V1\Tracker\PlayerStatsController::class, 'stats'])->name('tracker.api.player-stats');
    Route::get('/players/{id}/elo-history', [\App\Http\Controllers\Api\V1\Tracker\PlayerStatsController::class, 'eloHistory'])->name('tracker.api.player-elo-history');
    Route::get('/players/{id}/daily',       [\App\Http\Controllers\Api\V1\Tracker\PlayerStatsController::class, 'daily'])->name('tracker.api.player-daily');
    Route::get('/players/{id}/aliases',     [\App\Http\Controllers\Api\V1\Tracker\PlayerStatsController::class, 'aliases'])->name('tracker.api.player-aliases');

    // --- Tracker API Phase 2a: matches (read-only) ---
    Route::get('/matches',              [\App\Http\Controllers\Api\V1\Tracker\MatchController::class, 'index'])->name('tracker.api.matches');
    Route::get('/matches/{id}',         [\App\Http\Controllers\Api\V1\Tracker\MatchController::class, 'show'])->name('tracker.api.match-detail');
    Route::get('/matches/{id}/weapons', [\App\Http\Controllers\Api\V1\Tracker\MatchController::class, 'matchWeapons'])->name('tracker.api.match-weapons');
    Route::get('/players/{id}/matches', [\App\Http\Controllers\Api\V1\Tracker\MatchController::class, 'playerMatches'])->name('tracker.api.player-matches');

    // --- Tracker API Phase 2b: leaderboards (read-only) ---
    Route::get('/leaderboards',          [\App\Http\Controllers\Api\V1\Tracker\LeaderboardController::class, 'index'])->name('tracker.api.leaderboards');
    Route::get('/leaderboards/{metric}', [\App\Http\Controllers\Api\V1\Tracker\LeaderboardController::class, 'leaderboard'])->name('tracker.api.leaderboard');

    // --- Tracker API Phase 3: clans (read-only) ---
    Route::get('/clans/{id}',         [\App\Http\Controllers\Api\V1\Tracker\ClanController::class, 'show'])->name('tracker.api.clan-detail');
    Route::get('/clans/{id}/members', [\App\Http\Controllers\Api\V1\Tracker\ClanController::class, 'members'])->name('tracker.api.clan-members');
    Route::get('/clans/{id}/squads',  [\App\Http\Controllers\Api\V1\Tracker\ClanController::class, 'squads'])->name('tracker.api.clan-squads');

    // --- Tracker API Phase 4: maps (read-only) ---
    Route::get('/maps',                 [\App\Http\Controllers\Api\V1\Tracker\MapController::class, 'index'])->name('tracker.api.maps');
    Route::get('/maps/{name}/stats',    [\App\Http\Controllers\Api\V1\Tracker\MapController::class, 'show'])->name('tracker.api.map-detail');
    Route::get('/servers/{id}/maps',    [\App\Http\Controllers\Api\V1\Tracker\MapController::class, 'serverMaps'])->name('tracker.api.server-maps');

    // --- Tracker API Phase 5: kill feed (RtCW, read-only) ---
    Route::get('/players/{id}/kills', [\App\Http\Controllers\Api\V1\Tracker\KillController::class, 'playerKills'])->name('tracker.api.player-kills');
    Route::get('/servers/{id}/kills', [\App\Http\Controllers\Api\V1\Tracker\KillController::class, 'serverKills'])->name('tracker.api.server-kills');

    // --- Tracker API: server discovery (offline-capable picker source) ---
    Route::get('/servers/search', [\App\Http\Controllers\Api\V1\Tracker\ServerApiController::class, 'search'])->middleware('throttle:120,1,search')->name('tracker.api.server-search');
    Route::get('/matches/{id}/kills', [\App\Http\Controllers\Api\V1\Tracker\KillController::class, 'matchKills'])->name('tracker.api.match-kills');
    Route::get('/players/search',  [\App\Http\Controllers\Frontend\TrackerController::class, 'apiPlayerSearch'])->middleware('throttle:120,1,search')->name('tracker.api.player-search');
    Route::get('/players/top',     [\App\Http\Controllers\Frontend\TrackerController::class, 'apiTopPlayers'])->name('tracker.api.top-players');
    Route::get('/players/{id}',    [\App\Http\Controllers\Frontend\TrackerController::class, 'apiPlayer'])->name('tracker.api.player');
    Route::get('/maps/{mapName}',  [\App\Http\Controllers\Frontend\TrackerController::class, 'apiMapStats'])->name('tracker.api.map-stats');
    Route::get('/rankings',        [\App\Http\Controllers\Frontend\TrackerExtendedController::class, 'apiRankings'])->name('tracker.api.rankings');

    // Per-server detail endpoints (backed by materialized snapshot tables)
    Route::get('/servers/{id}',              [\App\Http\Controllers\Frontend\TrackerController::class, 'apiServerDetail'])->name('tracker.api.server-detail');
    Route::get('/servers/{id}/rank',         [\App\Http\Controllers\Frontend\TrackerController::class, 'apiServerRank'])->name('tracker.api.server-rank');
    Route::get('/servers/{id}/top-players',  [\App\Http\Controllers\Frontend\TrackerController::class, 'apiServerTopPlayers'])->name('tracker.api.server-top-players');
    Route::get('/servers/{id}/online',       [\App\Http\Controllers\Frontend\TrackerController::class, 'apiServerOnline'])->name('tracker.api.server-online');
    Route::get('/servers/{id}/history',      [\App\Http\Controllers\Frontend\TrackerController::class, 'apiServerHistory'])->name('tracker.api.server-history');
    Route::get('/clans',           [\App\Http\Controllers\Frontend\TrackerExtendedController::class, 'apiClans'])->name('tracker.api.clans');
});

// Relay nodes for the browser (WASM) client -- ticket issuing + agent callbacks
Route::prefix('v1/relay')->group(function () {
    Route::post('/connect',   [\App\Http\Controllers\Api\V1\Relay\RelayController::class, 'connect'])
        ->middleware('throttle:30,1,relay')
        ->name('relay.api.connect');

    Route::post('/heartbeat', [\App\Http\Controllers\Api\V1\Relay\RelayController::class, 'heartbeat'])
        ->middleware('throttle:600,1,relay-beat')
        ->name('relay.api.heartbeat');

    Route::post('/session',   [\App\Http\Controllers\Api\V1\Relay\RelayController::class, 'session'])
        ->middleware('throttle:1200,1,relay-session')
        ->name('relay.api.session');
});

// === Support bot API (HMAC-signed, used by wolffiles-bot) ===
Route::prefix('v1/support')
    ->middleware([\App\Http\Middleware\VerifySupportBotSignature::class, 'throttle:600,1,support'])
    ->group(function () {
        Route::get('/config',           [\App\Http\Controllers\Api\V1\Support\BotController::class, 'config']);
        Route::get('/categories',       [\App\Http\Controllers\Api\V1\Support\BotController::class, 'categories']);
        Route::post('/tickets',         [\App\Http\Controllers\Api\V1\Support\BotController::class, 'store']);
        Route::post('/inbound/message', [\App\Http\Controllers\Api\V1\Support\BotController::class, 'inboundMessage']);
        Route::post('/my-tickets',      [\App\Http\Controllers\Api\V1\Support\BotController::class, 'myTickets']);
    });
