<?php

/*
 * Beschreibung der öffentlichen API. Daraus entstehen die Seite /api-docs, /api/v1/openapi.json und die Speicherzeit
 * der Antworten (Middleware PublicApiCache). tests/Feature/ApiDocsTest.php vergleicht alles mit den Routen und mit
 * echten Antworten; die Texte stehen in lang/<sprache>/api.php unter e.<id> (Adresse), p.<name> (Parameter), f.<name> (Feld).
 *
 * Endpunkt: [Methode, Adresse, 'params' => …, 'returns' => …, 'errors' => […], 'cache' => Sekunden, 'limit' => Anfragen je Minute,
 *            'auth' => null|'token'|'clan', 'try' => Beispielwerte, 'type' => Inhaltstyp, wenn es kein JSON ist]
 * Feldtyp: int, num, str, bool, any, dec (Zahl als Text), date (ISO 8601), time (Serverzeit "JJJJ-MM-TT hh:mm:ss"), @Name (Schema),
 *          [x] Liste, {x} Objekt mit freien Schlüsseln, am Ende "?" = kann null sein, "|name" = Erklärung f.<name>.
 */

use App\Http\Controllers\Api\FileApiController;
use App\Models\File;

$int = fn (?int $default, int $min, ?int $max, array $more = []) => ['type' => 'int', 'default' => $default, 'min' => $min, 'max' => $max] + $more;
$enum = fn (array $values, ?string $default = null, array $more = []) => ['type' => 'str', 'enum' => $values, 'default' => $default] + $more;
$str = ['type' => 'str'];
$flag = $enum(['0', '1'], '0');
$id = ['id' => ['type' => 'int', 'in' => 'path', 'min' => 1]];
$offset = ['offset' => $int(0, 0, null)];
$page = fn (int $default, int $max) => ['limit' => $int($default, 1, $max)] + $offset;
$q = ['q' => ['type' => 'str', 'required' => true, 'minLength' => 2, 'maxLength' => 100]];
$body = fn (array $fields) => array_map(fn ($f) => $f + ['in' => 'body'], $fields);
$must = ['required' => true];

$filters = [
    'game' => $str, 'category' => $str, 'type' => $enum(array_keys(File::MAP_TYPES)), 'author' => $str,
    'year' => ['type' => 'int', 'min' => 1000, 'max' => 9999], 'video' => $flag,
];
$fileOffset = ['offset' => $int(0, 0, 100000)];
$files = ['count' => 'int', 'results' => ['@File'], 'meta' => '@Meta'];
$paged = fn (string $item, array $meta = []) => ['data' => [$item], 'meta' => $meta + ['count' => 'int', 'limit' => 'int', 'offset' => 'int', 'has_more' => 'bool|has_more']];
$laravel = fn (string $item) => [
    'data' => [$item], 'current_page?' => 'int', 'last_page?' => 'int', 'per_page?' => 'int', 'total?' => 'int', 'from?' => 'int?', 'to?' => 'int?',
    'path?' => 'str', 'first_page_url?' => 'str', 'last_page_url?' => 'str', 'next_page_url?' => 'str?', 'prev_page_url?' => 'str?', 'links?' => ['any'],
];
$clanPost = ['success' => 'bool', 'message' => 'str', 'post_id' => 'int'];
$upload = ['uploadId' => $must + $str, 'key' => $must + $str];

return [
    'sections' => [
        'files' => [
            'files' => ['GET', '/api/v1/files', 'limit' => 120, 'cache' => 60, 'errors' => [422], 'returns' => $files,
                'params' => ['q' => ['type' => 'str', 'minLength' => 2, 'maxLength' => 100]] + $filters + ['sort' => $enum(FileApiController::SORTS), 'limit' => $int(10, 1, 500)] + $fileOffset,
                'try' => ['type' => 'ctf', 'sort' => 'released_desc', 'limit' => 5]],
            'files_search' => ['GET', '/api/v1/files/search', 'limit' => 120, 'cache' => 60, 'errors' => [422], 'returns' => $files,
                'params' => $q + $filters + ['sort' => $enum(FileApiController::SORTS), 'limit' => $int(10, 1, 500)] + $fileOffset,
                'try' => ['q' => 'goldrush', 'limit' => 3]],
            'files_latest' => ['GET', '/api/v1/files/latest', 'cache' => 60, 'errors' => [422], 'returns' => $files,
                'params' => $filters + ['limit' => $int(10, 1, 500)] + $fileOffset, 'try' => ['limit' => 3]],
            'files_top' => ['GET', '/api/v1/files/top', 'cache' => 60, 'errors' => [422], 'returns' => ['period' => 'str'] + $files,
                'params' => ['period' => $enum(['week', 'month', 'all'], 'month')] + $filters + ['limit' => $int(10, 1, 25)] + $fileOffset, 'try' => ['period' => 'all', 'limit' => 3]],
            'files_trending' => ['GET', '/api/v1/files/trending', 'cache' => 60, 'errors' => [422], 'returns' => $files,
                'params' => $filters + ['limit' => $int(10, 1, 25)] + $fileOffset, 'try' => ['limit' => 3]],
            'files_featured' => ['GET', '/api/v1/files/featured', 'cache' => 60, 'errors' => [404], 'returns' => ['file' => '@File']],
            'files_random' => ['GET', '/api/v1/files/random', 'cache' => 0, 'errors' => [404, 422], 'returns' => ['file' => '@File'],
                'params' => $filters, 'try' => ['type' => 'trickjump']],
            'files_show' => ['GET', '/api/v1/files/{file}', 'cache' => 60, 'errors' => [404], 'returns' => '@FileDetail',
                'params' => ['file' => $str + ['in' => 'path']], 'try' => ['file' => '1']],
            'files_by_map' => ['GET', '/api/v1/files/by-map/{mapName}', 'cache' => 60, 'returns' => ['count' => 'int', 'results' => ['@File']],
                'params' => ['mapName' => $str + ['in' => 'path']], 'try' => ['mapName' => 'oasis']],
            'bots' => ['GET', '/api/v1/bots/{mapName}', 'limit' => 120, 'cache' => 600,
                'returns' => ['map' => 'str',
                    'collection' => [['game' => 'str', 'state' => 'str|bot_state', 'waypoints' => 'int', 'goals' => 'int', 'files' => ['str'], 'date' => 'str?|bot_date', 'download_url' => 'str']],
                    'results' => [['id' => 'int', 'title' => 'str', 'category' => 'str?', 'url' => 'str', 'files' => ['str'], 'download_url' => 'str']]],
                'params' => ['mapName' => $str + ['in' => 'path']], 'try' => ['mapName' => 'goldrush']],
            'bots_download' => ['GET', '/api/v1/bots/{mapName}/download', 'limit' => 30, 'errors' => [404, 413, 422], 'type' => 'application/zip',
                'params' => ['mapName' => $str + ['in' => 'path'], 'file' => ['type' => 'int', 'min' => 1]], 'try' => ['mapName' => 'goldrush']],
        ],
        'site' => [
            'stats' => ['GET', '/api/v1/stats', 'cache' => 300, 'returns' => [
                'total_files' => 'int', 'total_downloads' => 'int', 'total_maps' => 'int', 'total_users' => 'int', 'total_comments' => 'int',
                'total_lua_scripts' => 'int', 'pending_files' => 'int', 'categories' => [['name' => 'str', 'files' => 'int']]]],
            'categories' => ['GET', '/api/v1/categories', 'cache' => 60, 'returns' => ['data' => [['id' => 'int', 'name' => 'str', 'slug' => 'str', 'children' => [['id' => 'int', 'name' => 'str', 'slug' => 'str']]]]]],
            'uploader_tree' => ['GET', '/api/v1/uploader/tree', 'cache' => 60, 'returns' => [
                'data' => [['slug' => 'str', 'name' => 'str', 'icon' => 'str?', 'categories' => [['id' => 'int', 'slug' => 'str', 'name' => 'str', 'icon' => 'str?']]]], 'fetched_at' => 'date', 'version' => 'int']],
            'wiki_search' => ['GET', '/api/v1/wiki/search', 'limit' => 120, 'cache' => 60, 'errors' => [422], 'params' => $q + ['limit' => $int(5, 1, 20)], 'try' => ['q' => 'mapping'],
                'returns' => ['count' => 'int', 'results' => [['id' => 'int', 'title' => 'str', 'slug' => 'str', 'excerpt' => 'str', 'category' => 'str?', 'author' => 'str?', 'view_count' => 'int', 'url' => 'str']]]],
            'tutorials_search' => ['GET', '/api/v1/tutorials/search', 'limit' => 120, 'cache' => 60, 'errors' => [422], 'params' => $q + ['limit' => $int(5, 1, 20)], 'try' => ['q' => 'install'],
                'returns' => ['count' => 'int', 'results' => [['id' => 'int', 'title' => 'str', 'slug' => 'str', 'excerpt' => 'str', 'category' => 'str?', 'difficulty' => 'str?', 'estimated_minutes' => 'int?',
                    'author' => 'str?', 'helpful_percentage' => 'num?', 'view_count' => 'int', 'url' => 'str']]]],
            'openapi' => ['GET', '/api/v1/openapi.json', 'cache' => 3600, 'returns' => 'any'],
        ],
        'servers' => [
            'online' => ['GET', '/api/v1/tracker/online', 'cache' => 15, 'returns' => ['players_online' => 'int', 'servers_online' => 'int']],
            'tracker_stats' => ['GET', '/api/v1/tracker/stats', 'cache' => 60, 'returns' => [
                'servers_online' => 'int', 'servers_tracked' => 'int', 'players_online' => 'int', 'players_tracked' => 'int', 'games' => [['name' => 'str', 'servers_online' => 'int']]]],
            'servers' => ['GET', '/api/v1/tracker/servers', 'cache' => 15, 'params' => ['game' => $str + ['text' => 'game_slug']], 'try' => ['game' => 'etl'], 'returns' => [[
                'id' => 'int', 'game_id' => 'int', 'hostname_html' => 'str?', 'hostname_clean' => 'str?', 'ip' => 'str', 'port' => 'int', 'current_map' => 'str?', 'current_players' => 'int',
                'max_players' => 'int', 'gametype' => 'str?', 'mod_name' => 'str?', 'country_code' => 'str?', 'is_online' => 'bool', 'needs_password' => 'bool', 'game' => '@Game']]],
            'servers_top' => ['GET', '/api/v1/tracker/servers/top', 'cache' => 15, 'params' => ['limit' => $int(10, 1, 25)], 'try' => ['limit' => 5], 'returns' => ['servers' => [[
                'id' => 'int', 'name' => 'str?', 'ip' => 'str', 'port' => 'int', 'game' => 'str', 'map' => 'str?', 'players' => 'int', 'max_players' => 'int', 'country' => 'str?', 'mod' => 'str?', 'url' => 'str']]]],
            'servers_search' => ['GET', '/api/v1/tracker/servers/search', 'limit' => 120, 'cache' => 60, 'try' => ['q' => 'legacy', 'limit' => 5],
                'params' => ['q' => ['type' => 'str', 'minLength' => 2, 'text' => 'q_server'], 'game' => $str + ['text' => 'game_slug']] + $page(25, 100),
                'returns' => $paged('@ServerResult', ['query' => 'str?', 'min_query' => 'int'])],
            'server' => ['GET', '/api/v1/tracker/servers/{id}', 'cache' => 15, 'errors' => [404], 'params' => $id, 'try' => ['id' => 270], 'returns' => [
                'id' => 'int', 'game_id' => 'int', 'hostname' => 'str?', 'hostname_clean' => 'str?', 'hostname_html' => 'str?', 'ip' => 'str', 'port' => 'int', 'country_code' => 'str?', 'city' => 'str?',
                'current_map' => 'str?', 'current_players' => 'int', 'max_players' => 'int', 'gametype' => 'str?', 'mod_name' => 'str?', 'is_online' => 'bool', 'needs_password' => 'bool',
                'last_poll_at' => 'date?', 'banner_url' => 'str', 'embed_url' => 'str']],
            'server_online' => ['GET', '/api/v1/tracker/servers/{id}/online', 'cache' => 15, 'params' => $id, 'try' => ['id' => 270], 'returns' => ['server_id' => 'int', 'count' => 'int', 'players' => [[
                'player_id' => 'int', 'name' => 'str?', 'name_html' => 'str?', 'country_code' => 'str?', 'score' => 'int', 'ping' => 'int?', 'team' => 'str?', 'map' => 'str?', 'started_at' => 'time']]]],
            'server_history' => ['GET', '/api/v1/tracker/servers/{id}/history', 'cache' => 60, 'params' => $id + ['hours' => $int(24, 1, 168)], 'try' => ['id' => 270, 'hours' => 24], 'returns' => [
                'server_id' => 'int', 'hours' => 'int', 'count' => 'int', 'points' => [['polled_at' => 'time', 'players' => 'int', 'max_players' => 'int', 'map' => 'str?', 'gametype' => 'str?']]]],
            'server_rank' => ['GET', '/api/v1/tracker/servers/{id}/rank', 'cache' => 60, 'errors' => [404], 'params' => $id, 'try' => ['id' => 270], 'returns' => [
                'server_id' => 'int', 'game_id' => 'int', 'rank' => 'int', 'total_in_game' => 'int', 'avg_players_30d' => 'num', 'polls_counted' => 'int', 'computed_at' => 'time|computed_at']],
            'server_top_players' => ['GET', '/api/v1/tracker/servers/{id}/top-players', 'cache' => 60, 'params' => $id, 'try' => ['id' => 270], 'returns' => ['server_id' => 'int', 'count' => 'int',
                'players' => [['rank' => 'int', 'player_id' => 'int', 'name' => 'str', 'name_html' => 'str?', 'total_xp' => 'int', 'total_minutes' => 'int']], 'computed_at' => 'time?|computed_at']],
            'server_maps' => ['GET', '/api/v1/tracker/servers/{id}/maps', 'cache' => 60, 'errors' => [404], 'params' => $id + $page(50, 200), 'try' => ['id' => 152, 'limit' => 5], 'returns' => $paged('@ServerMap', ['server_id' => 'int'])],
            'server_kills' => ['GET', '/api/v1/tracker/servers/{id}/kills', 'cache' => 60, 'errors' => [404], 'params' => $id + ['exclude_bots' => $flag] + $page(50, 200), 'try' => ['id' => 26707, 'limit' => 5],
                'returns' => $paged('@Kill', ['server_id' => 'int', 'source' => 'str|source'])],
        ],
        'players' => [
            'players_search' => ['GET', '/api/v1/tracker/players/search', 'limit' => 120, 'cache' => 60, 'params' => ['q' => ['type' => 'str', 'required' => true, 'minLength' => 2, 'text' => 'q_player']], 'try' => ['q' => 'ninja'],
                'returns' => ['players' => [['id' => 'int', 'name' => 'str?', 'country' => 'str?', 'elo' => 'dec?', 'last_seen' => 'str?|last_seen', 'url' => 'str']]]],
            'players_top' => ['GET', '/api/v1/tracker/players/top', 'cache' => 300, 'params' => ['sort' => $enum(['elo', 'playtime', 'kills', 'kd'], 'elo', ['text' => 'sort_players']), 'limit' => $int(10, 1, 25)], 'try' => ['limit' => 5],
                'returns' => ['players' => [['id' => 'int', 'name' => 'str?', 'country' => 'str?', 'elo' => 'dec?', 'kills' => 'int|kd', 'deaths' => 'int|kd', 'kd' => 'num|kd', 'play_time_hours' => 'num', 'url' => 'str']]]],
            'player' => ['GET', '/api/v1/tracker/players/{id}', 'cache' => 60, 'errors' => [404], 'params' => $id, 'try' => ['id' => 11], 'returns' => [
                'id' => 'int', 'name' => 'str?', 'country' => 'str?', 'elo' => 'dec?', 'elo_peak' => 'dec?', 'kills' => 'int|kd', 'deaths' => 'int|kd', 'kd' => 'num|kd', 'total_xp' => 'int', 'play_time_hours' => 'num',
                'total_sessions' => 'int', 'first_seen' => 'date?', 'last_seen' => 'date?',
                'recent_sessions' => [['server' => 'str?', 'map' => 'str?', 'duration' => 'str', 'kills' => 'int', 'deaths' => 'int', 'started_at' => 'date?']], 'url' => 'str']],
            'player_stats' => ['GET', '/api/v1/tracker/players/{id}/stats', 'cache' => 60, 'errors' => [404], 'params' => $id, 'try' => ['id' => 11], 'returns' => ['data' => [
                'player_id' => 'int|merged',
                'totals' => ['kills' => 'int|kd', 'deaths' => 'int|kd', 'kd_ratio' => 'num|kd', 'xp' => 'int', 'play_time_minutes' => 'int', 'sessions' => 'int'],
                'enhanced' => ['available' => 'bool|enhanced', 'kills' => 'int', 'deaths' => 'int', 'headshots' => 'int', 'damage' => 'int', 'matches' => 'int', 'kd_ratio' => 'num', 'headshot_pct' => 'num'],
                'elo' => ['rating' => 'num?', 'peak' => 'num?', 'games' => 'int', 'level' => 'int']]]],
            'player_weapons' => ['GET', '/api/v1/tracker/players/{id}/weapons', 'cache' => 60, 'errors' => [404], 'params' => $id, 'try' => ['id' => 379],
                'returns' => ['data' => ['@WeaponStats'], 'meta' => ['player_id' => 'int', 'count' => 'int']]],
            'player_aliases' => ['GET', '/api/v1/tracker/players/{id}/aliases', 'cache' => 60, 'errors' => [404], 'params' => $id + ['limit' => $int(100, 1, 500)], 'try' => ['id' => 11, 'limit' => 5], 'returns' => [
                'data' => [['name' => 'str|name', 'name_clean' => 'str', 'name_html' => 'str?', 'times_used' => 'int', 'first_seen_at' => 'time?', 'last_seen_at' => 'time?']],
                'meta' => ['player_id' => 'int', 'count' => 'int', 'limit' => 'int']]],
            'player_matches' => ['GET', '/api/v1/tracker/players/{id}/matches', 'cache' => 60, 'errors' => [404], 'params' => $id + $page(25, 100), 'try' => ['id' => 379, 'limit' => 5], 'returns' => $paged('@PlayerMatch', ['player_id' => 'int'])],
            'player_kills' => ['GET', '/api/v1/tracker/players/{id}/kills', 'cache' => 60, 'errors' => [400, 404], 'params' => $id + ['role' => $enum(['kills', 'deaths'], 'kills'), 'exclude_bots' => $flag] + $page(50, 200),
                'try' => ['id' => 46614, 'limit' => 5], 'returns' => $paged('@Kill', ['player_id' => 'int', 'role' => 'str', 'source' => 'str|source'])],
            'player_elo' => ['GET', '/api/v1/tracker/players/{id}/elo-history', 'cache' => 60, 'errors' => [404], 'params' => $id + ['game_id' => ['type' => 'int', 'min' => 1]] + $page(100, 500), 'try' => ['id' => 11], 'returns' => [
                'data' => [['game_id' => 'int', 'elo_before' => 'num', 'elo_after' => 'num', 'change' => 'num', 'reason' => 'str', 'recorded_at' => 'time']],
                'meta' => ['player_id' => 'int', 'total' => 'int', 'count' => 'int', 'limit' => 'int', 'offset' => 'int']]],
            'player_daily' => ['GET', '/api/v1/tracker/players/{id}/daily', 'cache' => 60, 'errors' => [404], 'params' => $id + ['game_id' => ['type' => 'int', 'min' => 1], 'limit' => $int(90, 1, 365)], 'try' => ['id' => 11], 'returns' => [
                'data' => [['date' => 'str', 'game_id' => 'int', 'play_time_minutes' => 'int', 'sessions' => 'int', 'kills' => 'int', 'deaths' => 'int', 'xp' => 'int', 'servers_played' => 'int', 'maps_played' => 'int']],
                'meta' => ['player_id' => 'int', 'count' => 'int', 'limit' => 'int']]],
        ],
        'matches' => [
            'matches' => ['GET', '/api/v1/tracker/matches', 'cache' => 60, 'params' => ['server_id' => ['type' => 'int', 'min' => 1], 'map' => $str] + $page(25, 100), 'try' => ['limit' => 5], 'returns' => $paged('@Match')],
            'match' => ['GET', '/api/v1/tracker/matches/{id}', 'cache' => 60, 'errors' => [404], 'params' => $id, 'try' => ['id' => 33812], 'returns' => [
                'data' => ['match' => '@MatchDetail', 'scoreboard' => ['@Score']], 'meta' => ['player_count' => 'int']]],
            'match_weapons' => ['GET', '/api/v1/tracker/matches/{id}/weapons', 'cache' => 60, 'errors' => [404], 'params' => $id, 'try' => ['id' => 33812], 'returns' => [
                'data' => [['player_id' => 'int', 'name' => 'str?', 'name_clean' => 'str?', 'kills' => 'int?', 'weapons' => ['@WeaponStats']]], 'meta' => ['match_id' => 'int', 'player_count' => 'int']]],
            'match_kills' => ['GET', '/api/v1/tracker/matches/{id}/kills', 'cache' => 60, 'errors' => [404], 'params' => $id + ['exclude_bots' => $flag] + $page(200, 1000), 'try' => ['id' => 25941, 'limit' => 5],
                'returns' => $paged('@Kill', ['match_id' => 'int', 'source' => 'str|source'])],
        ],
        'boards' => [
            'leaderboards' => ['GET', '/api/v1/tracker/leaderboards', 'cache' => 300, 'returns' => ['data' => ['metrics' => ['str'], 'periods' => ['str'], 'notes' => '{str}']]],
            'leaderboard' => ['GET', '/api/v1/tracker/leaderboards/{metric}', 'cache' => 300, 'errors' => [400],
                'params' => ['metric' => $enum(['elo', 'xp', 'kills', 'deaths', 'playtime', 'headshots'], null, ['in' => 'path']), 'period' => $enum(['alltime', 'daily', 'weekly', 'monthly'], 'alltime')] + $page(25, 100),
                'try' => ['metric' => 'elo', 'limit' => 5], 'returns' => $paged('@BoardEntry', ['metric' => 'str', 'period' => 'str', 'period_date' => 'str?|period_date'])],
            'rankings' => ['GET', '/api/v1/tracker/rankings', 'cache' => 300, 'params' => ['period' => $enum(['alltime', 'daily', 'weekly', 'monthly'], 'alltime'), 'limit' => $int(50, 1, 500), 'page' => $int(1, 1, null)],
                'try' => ['period' => 'weekly', 'limit' => 5], 'returns' => $laravel('@Ranking')],
        ],
        'clans' => [
            'clans' => ['GET', '/api/v1/tracker/clans', 'cache' => 60, 'params' => ['q' => $str + ['text' => 'q_clan'], 'limit' => $int(50, 1, 500), 'page' => $int(1, 1, null)], 'try' => ['limit' => 5], 'returns' => $laravel('@Clan')],
            'clan' => ['GET', '/api/v1/tracker/clans/{id}', 'cache' => 60, 'errors' => [404], 'params' => $id, 'try' => ['id' => 3], 'returns' => ['data' => [
                'id' => 'int', 'tag' => 'str', 'tag_clean' => 'str', 'name' => 'str?', 'description' => 'str?', 'website' => 'str?', 'discord' => 'str?', 'country' => 'str?', 'country_code' => 'str?',
                'members' => ['total' => 'int', 'active' => 'int'], 'squad_count' => 'int', 'avg_elo' => 'num', 'total_play_time_minutes' => 'int', 'status' => 'str', 'is_verified' => 'bool',
                'first_seen_at' => 'time?', 'last_seen_at' => 'time?']]],
            'clan_members' => ['GET', '/api/v1/tracker/clans/{id}/members', 'cache' => 60, 'errors' => [404], 'params' => $id + ['squad_id' => ['type' => 'int', 'min' => 1], 'include_inactive' => $flag] + $page(100, 500),
                'try' => ['id' => 3, 'limit' => 5], 'returns' => $paged('@ClanMember', ['clan_id' => 'int'])],
            'clan_squads' => ['GET', '/api/v1/tracker/clans/{id}/squads', 'cache' => 60, 'errors' => [404], 'params' => $id, 'try' => ['id' => 3], 'returns' => [
                'data' => [['id' => 'int', 'name' => 'str', 'description' => 'str?', 'member_count' => 'int']], 'meta' => ['clan_id' => 'int', 'count' => 'int']]],
        ],
        'maps' => [
            'maps' => ['GET', '/api/v1/tracker/maps', 'cache' => 300, 'params' => ['sort' => $enum(['time', 'played', 'servers', 'peak', 'recent'], 'time', ['text' => 'sort_maps']), 'q' => $str + ['text' => 'q_map']] + $page(50, 200),
                'try' => ['sort' => 'time', 'limit' => 5], 'returns' => $paged('@Map', ['sort' => 'str'])],
            'map_now' => ['GET', '/api/v1/tracker/maps/{mapName}', 'cache' => 60, 'params' => ['mapName' => $str + ['in' => 'path']], 'try' => ['mapName' => 'oasis'], 'returns' => [
                'map_name' => 'str', 'servers_playing_now' => 'int', 'servers' => [['id' => 'int', 'name' => 'str?', 'ip' => 'str', 'port' => 'int', 'game' => 'str', 'players' => 'int', 'max_players' => 'int',
                    'country' => 'str?', 'mod' => 'str?', 'connect' => 'str', 'url' => 'str']], 'total_times_played' => 'int', 'avg_players' => 'num', 'peak_players' => 'int', 'last_played_at' => 'time?']],
            'map_stats' => ['GET', '/api/v1/tracker/maps/{name}/stats', 'cache' => 300, 'errors' => [404], 'params' => ['name' => $str + ['in' => 'path', 'text' => 'mapName'], 'limit' => $int(10, 1, 50, ['text' => 'limit_servers'])], 'try' => ['name' => 'oasis', 'limit' => 5], 'returns' => [
                'data' => ['map' => '@Map', 'top_servers' => [['server' => '@Ref', 'times_played' => 'int', 'total_time_minutes' => 'int', 'avg_players' => 'num', 'peak_players' => 'int', 'last_played_at' => 'time?']]], 'meta' => ['server_count' => 'int']]],
        ],
        'images' => [
            'server_banner' => ['GET', '/tracker/server/{server}/banner.png', 'limit' => null, 'cache' => 30, 'type' => 'image/png', 'errors' => [404], 'params' => ['server' => ['type' => 'int', 'in' => 'path', 'min' => 1]], 'try' => ['server' => 270]],
            'server_embed' => ['GET', '/tracker/server/{server}/embed', 'limit' => null, 'cache' => 30, 'type' => 'text/html', 'errors' => [404],
                'params' => ['server' => ['type' => 'int', 'in' => 'path', 'min' => 1], 'w' => $int(240, 200, 600), 'map' => $enum(['0', '1'], '1', ['text' => 'embed_map']), 'cur' => $enum(['0', '1'], '1'), 'top' => $enum(['0', '1'], '1')], 'try' => ['server' => 270, 'w' => 300]],
            'player_banner' => ['GET', '/tracker/player/{player}/banner.png', 'limit' => null, 'cache' => 30, 'type' => 'image/png', 'errors' => [404], 'params' => ['player' => ['type' => 'int', 'in' => 'path', 'min' => 1], 'variant' => $int(1, 1, 4)], 'try' => ['player' => 11]],
            'player_embed' => ['GET', '/tracker/player/{player}/embed', 'limit' => null, 'cache' => 120, 'type' => 'text/html', 'errors' => [404], 'params' => ['player' => ['type' => 'int', 'in' => 'path', 'min' => 1], 'variant' => $int(1, 1, 4), 'w' => $int(240, 200, 600)], 'try' => ['player' => 11]],
        ],
        'account' => [
            'login' => ['POST', '/api/v1/auth/login', 'limit' => 10, 'errors' => [422], 'params' => $body(['email' => $must + $str + ['text' => 'login'], 'password' => $must + $str]),
                'try' => ['email' => 'name', 'password' => '...'], 'returns' => ['token' => 'str|token', 'user' => ['id' => 'int', 'name' => 'str', 'email' => 'str', 'avatar_url' => 'str?', 'role' => 'str']]],
            'register' => ['POST', '/api/v1/auth/register', 'limit' => 5, 'status' => 201, 'errors' => [422], 'params' => $body(['name' => $must + $str + ['minLength' => 3, 'maxLength' => 30, 'text' => 'user_name'], 'email' => $must + $str,
                'password' => $must + $str + ['minLength' => 8], 'password_confirmation' => $must + $str]),
                'try' => ['name' => 'name', 'email' => 'name@example.com', 'password' => '...', 'password_confirmation' => '...'], 'returns' => ['token' => 'str|token', 'user' => ['id' => 'int', 'name' => 'str', 'email' => 'str', 'role' => 'str']]],
            'me' => ['GET', '/api/v1/auth/me', 'limit' => 120, 'auth' => 'token', 'errors' => [401], 'returns' => ['data' => ['id' => 'int', 'name' => 'str', 'email' => 'str', 'avatar_url' => 'str?', 'role' => 'str', 'uploads' => 'int']]],
            'logout' => ['POST', '/api/v1/auth/logout', 'limit' => 120, 'auth' => 'token', 'errors' => [401], 'returns' => ['message' => 'str']],
            'files_my' => ['GET', '/api/v1/files/my', 'limit' => 120, 'auth' => 'token', 'errors' => [401], 'params' => ['per_page' => $int(50, 1, 100, ['text' => 'limit']), 'page' => $int(1, 1, null)], 'returns' => ['data' => ['@MyFile'], 'total' => 'int', 'per_page' => 'int', 'current_page' => 'int']],
            'files_store' => ['POST', '/api/v1/files', 'limit' => 30, 'status' => 201, 'auth' => 'token', 'body' => 'multipart/form-data', 'errors' => [401, 409, 422],
                'params' => $body(['file' => ['type' => 'file', 'text' => 'upload_file'], 'title' => $must + $str + ['maxLength' => 255], 'category_id' => $must + ['type' => 'int'], 'description' => $str + ['maxLength' => 5000], 'version' => $str + ['maxLength' => 50],
                    'original_author' => $str + ['maxLength' => 255], 'game' => $str + ['text' => 'upload_game'], 'tags[]' => $str + ['text' => 'tags'], 'screenshots[]' => ['type' => 'file', 'text' => 'screenshots'],
                    'file_s3_key' => $str, 'file_filename' => $str + ['text' => 'after_parts'], 'file_size' => ['type' => 'int', 'text' => 'after_parts'], 'file_hash' => $str, 'file_content_type' => $str + ['text' => 'after_parts']]),
                'try' => ['title' => 'My map', 'category_id' => 10, 'file' => '@my_map.pk3'],
                'returns' => ['data' => ['id' => 'int', 'title' => 'str', 'status' => 'str', 'game' => 'str?', 'url' => 'str', 'tags_count' => 'int', 'screenshots' => 'int']]],
            'upload_init' => ['POST', '/api/v1/upload-api/init', 'auth' => 'token', 'errors' => [401, 409, 422], 'params' => $body(['filename' => $must + $str, 'size' => $must + $int(null, 1, 5368709120, ['text' => 'upload_size']), 'target' => $must + $enum(['files', 'demos', 'fastdl']),
                'content_type' => $str + ['text' => 'after_parts'], 'file_hash' => $str]), 'try' => ['filename' => 'my_map.pk3', 'size' => 734003200, 'target' => 'files'], 'returns' => ['uploadId' => 'str', 'key' => 'str']],
            'upload_sign' => ['POST', '/api/v1/upload-api/sign', 'auth' => 'token', 'errors' => [401, 403, 422], 'params' => $body($upload + ['partNumber' => $must + $int(null, 1, 10000)]), 'try' => ['uploadId' => '...', 'key' => '...', 'partNumber' => 1], 'returns' => ['url' => 'str']],
            'upload_complete' => ['POST', '/api/v1/upload-api/complete', 'auth' => 'token', 'errors' => [401, 403, 422], 'params' => $body($upload + ['parts' => $must + ['type' => 'any']]), 'try' => ['uploadId' => '...', 'key' => '...', 'parts' => [['PartNumber' => 1, 'ETag' => '...']]],
                'returns' => ['success' => 'bool', 'key' => 'str', 'url' => 'str', 'target' => 'str', 'filename' => 'str', 'size' => 'int', 'file_hash' => 'str?', 'content_type' => 'str?']],
            'upload_abort' => ['POST', '/api/v1/upload-api/abort', 'auth' => 'token', 'errors' => [401, 403, 422], 'params' => $body($upload), 'try' => ['uploadId' => '...', 'key' => '...'], 'returns' => ['success' => 'bool']],
        ],
        'clantool' => [
            'clan_version' => ['GET', '/api/v1/clan/version', 'returns' => ['version' => 'str', 'download_url' => 'str?', 'changelog' => 'str?', 'force_update' => 'bool']],
            'clan_me' => ['GET', '/api/v1/clan/me', 'limit' => 60, 'auth' => 'clan', 'errors' => [401, 403], 'returns' => ['id' => 'int', 'name' => 'str', 'tag' => 'str?', 'logo' => 'str?']],
            'clan_news' => ['POST', '/api/v1/clan/news', 'limit' => 60, 'status' => 201, 'auth' => 'clan', 'errors' => [401, 403, 422], 'params' => $body(['title' => $must + $str + ['maxLength' => 255], 'content' => $must + $str, 'excerpt' => $str + ['maxLength' => 500]]),
                'try' => ['title' => 'Title', 'content' => 'Text'], 'returns' => $clanPost],
            'clan_event' => ['POST', '/api/v1/clan/event', 'limit' => 60, 'status' => 201, 'auth' => 'clan', 'errors' => [401, 403, 422], 'params' => $body(['title' => $must + $str + ['maxLength' => 255], 'content' => $must + $str, 'event_date' => $must + $str, 'event_location' => $str + ['maxLength' => 255], 'excerpt' => $str + ['maxLength' => 500]]),
                'try' => ['title' => 'Title', 'content' => 'Text', 'event_date' => '2027-02-01 20:00'], 'returns' => $clanPost],
            'clan_match' => ['POST', '/api/v1/clan/match', 'limit' => 60, 'status' => 201, 'auth' => 'clan', 'errors' => [401, 403, 422], 'params' => $body(['title' => $must + $str + ['maxLength' => 255], 'content' => $must + $str, 'match_opponent' => $must + $str + ['maxLength' => 100], 'match_result' => $str + ['maxLength' => 50],
                'match_map' => $str + ['maxLength' => 100], 'event_date' => $str]), 'try' => ['title' => 'Title', 'content' => 'Text', 'match_opponent' => 'Clan'], 'returns' => $clanPost],
            'clan_recruitment' => ['POST', '/api/v1/clan/recruitment', 'limit' => 60, 'status' => 201, 'auth' => 'clan', 'errors' => [401, 403, 422], 'params' => $body(['title' => $must + $str + ['maxLength' => 255], 'content' => $must + $str, 'excerpt' => $str + ['maxLength' => 500], 'recruitment_requirements' => ['type' => 'any']]),
                'try' => ['title' => 'Title', 'content' => 'Text'], 'returns' => $clanPost],
        ],
    ],

    'schemas' => [
        'Meta' => ['count' => 'int', 'limit' => 'int', 'offset' => 'int', 'has_more' => 'bool|has_more'],
        'Error' => ['error?' => 'str|error', 'message?' => 'str|message', 'errors?' => '{any}|errors', 'allowed?' => ['str'], 'reason?' => 'str', 'detail?' => 'str'],
        'Ref' => ['id' => 'int', 'name' => 'str?'],
        'Objectives' => ['axis?' => ['str'], 'allies?' => ['str'], 'goals?' => ['str']],
        'File' => $file = [
            'id' => 'int', 'title' => 'str', 'slug' => 'str', 'category' => 'str?', 'game' => 'str?', 'map_name' => 'str?', 'file_size' => 'str|file_size', 'download_count' => 'int', 'average_rating' => 'dec|average_rating',
            'url' => 'str', 'download_url' => 'str', 'thumbnail' => 'str?', 'author' => 'str?|author', 'original_author' => 'str?|original_author', 'released' => 'str?|released', 'released_approx' => 'bool|released_approx',
            'objectives' => '{@Objectives}?|objectives', 'map_type' => 'str?|map_type', 'youtube_id' => 'str?|youtube_id', 'uploader' => 'str?', 'published_at' => 'date?', 'mod_compatibility' => 'any', 'readme_content' => 'str?',
        ],
        'FileDetail' => $file + [
            'description' => 'str?', 'version' => 'str?', 'tags' => ['str'], 'screenshots' => ['str'], 'family_id' => 'int?|family_id', 'versions' => ['@Version'],
        ],
        'Version' => [
            'id' => 'int', 'title' => 'str', 'slug' => 'str', 'version' => 'str?', 'is_newest' => 'bool|is_newest', 'released' => 'str?', 'released_approx' => 'bool', 'published_at' => 'date?', 'file_size' => 'str',
            'download_count' => 'int', 'url' => 'str', 'download_url' => 'str',
        ],
        'MyFile' => [
            'id' => 'int', 'title' => 'str', 'slug' => 'str', 'status' => 'str', 'rejection_reason' => 'str?', 'game' => 'str?', 'version' => 'str?', 'category' => 'str?', 'tags' => ['str'], 'file_name' => 'str?',
            'file_size' => 'int?|bytes', 'download_count' => 'int', 'thumbnail' => 'str?', 'created_at' => 'date?', 'published_at' => 'date?', 'url' => 'str',
        ],
        'Game' => [
            'id' => 'int', 'name' => 'str', 'slug' => 'str', 'short_name' => 'str', 'protocol_version' => 'int', 'default_port' => 'int', 'query_type' => 'str', 'icon' => 'str?', 'color' => 'str', 'is_active' => 'bool', 'sort_order' => 'int',
            'created_at' => 'date?', 'updated_at' => 'date?',
        ],
        'ServerResult' => [
            'id' => 'int', 'game_id' => 'int', 'hostname' => 'str?', 'hostname_html' => 'str?', 'ip' => 'str', 'port' => 'int', 'address' => 'str', 'country' => 'str?', 'country_code' => 'str?', 'gametype' => 'str?', 'mod' => 'str?',
            'mod_version' => 'str?', 'engine' => 'str?', 'current_map' => 'str?', 'current_players' => 'int', 'max_players' => 'int', 'is_online' => 'bool', 'needs_password' => 'bool', 'last_seen_at' => 'time?',
        ],
        'ServerMap' => ['map_name' => 'str', 'times_played' => 'int', 'total_time_minutes' => 'int', 'avg_players' => 'num', 'peak_players' => 'int', 'last_played_at' => 'time?'],
        'Weapon' => ['name' => 'str', 'slug' => 'str', 'category' => 'str', 'side' => 'str', 'icon' => 'str?'],
        'WeaponStats' => ['weapon_bit' => 'int', 'weapon' => '@Weapon?', 'hits' => 'int', 'attempts' => 'int', 'kills' => 'int', 'deaths' => 'int', 'headshots' => 'int', 'accuracy' => 'num|accuracy'],
        'KillPlayer' => ['player_id' => 'int?', 'slot' => 'int', 'name' => 'str?', 'name_clean' => 'str?', 'is_bot' => 'bool'],
        'Kill' => ['id' => 'int', 'killer' => '@KillPlayer', 'victim' => '@KillPlayer', 'weapon_key' => 'str', 'category' => 'str', 'mod_index' => 'int', 'is_frag' => 'bool', 'is_world' => 'bool', 'killed_at' => 'time', 'server_id' => 'int', 'match_id' => 'int?'],
        'PlayerMatch' => [
            'match_id' => 'int', 'map_name' => 'str?', 'server' => '@Ref', 'started_at' => 'time?', 'team' => 'int?|team', 'class' => 'int?|class', 'kills' => 'int', 'deaths' => 'int', 'headshots' => 'int', 'gibs' => 'int', 'score' => 'int',
            'accuracy_pct' => 'num?', 'playtime_seconds' => 'int',
        ],
        'Match' => $match = [
            'id' => 'int', 'server' => '@Ref', 'map_name' => 'str', 'started_at' => 'time', 'ended_at' => 'time?', 'duration_seconds' => 'int?', 'end_reason' => 'str?',
            'players' => ['max' => 'int', 'avg' => 'num', 'at_start' => 'int?', 'at_end' => 'int?'], 'totals' => ['kills' => 'int', 'deaths' => 'int'],
        ],
        'TeamCount' => ['total' => 'int?', 'allies' => 'int?', 'axis' => 'int?', 'spectator' => 'int?'],
        'MatchDetail' => array_replace($match, ['players' => ['max' => 'int', 'avg' => 'num', 'at_start' => '@TeamCount', 'at_end' => '@TeamCount']]),
        'Score' => [
            'player_id' => 'int', 'name' => 'str', 'name_clean' => 'str?', 'slot' => 'int?', 'team' => 'int?|team', 'class' => 'int?|class', 'kills' => 'int', 'deaths' => 'int', 'headshots' => 'int', 'gibs' => 'int', 'suicides' => 'int', 'team_kills' => 'int',
            'kill_assists' => 'int', 'revives_given' => 'int', 'revives_received' => 'int', 'objectives_taken' => 'int', 'damage_given' => 'int', 'damage_received' => 'int', 'accuracy_pct' => 'num?', 'score' => 'int', 'ping_avg' => 'int',
            'playtime_seconds' => 'int', 'time_played_pct' => 'num?',
        ],
        'PlayerRef' => ['id' => 'int', 'name' => 'str?|name', 'name_clean' => 'str?', 'name_html' => 'str?', 'country_code' => 'str?'],
        'BoardEntry' => ['position' => 'int', 'player' => '@PlayerRef', 'value' => 'num?|value', 'stats' => ['elo' => 'num?', 'xp' => 'int', 'kills' => 'int', 'deaths' => 'int', 'playtime_minutes' => 'int', 'headshots?' => 'int?', 'sessions?' => 'int']],
        'Ranking' => [
            'id' => 'int', 'player_id' => 'int', 'period' => 'str', 'period_date' => 'date', 'rank' => 'int', 'elo_rating' => 'dec', 'elo_change' => 'int', 'total_xp' => 'int', 'playtime_minutes' => 'int', 'sessions_count' => 'int', 'kills' => 'int', 'deaths' => 'int',
            'servers_played' => 'int', 'maps_played' => 'int', 'created_at' => 'date?', 'updated_at' => 'date?', 'player' => ['id' => 'int', 'name' => 'str?', 'name_clean' => 'str?', 'country_code' => 'str?', 'elo_rating' => 'dec?'],
        ],
        'Clan' => [
            'id' => 'int', 'tag' => 'str', 'tag_clean' => 'str', 'name' => 'str?', 'description' => 'str?', 'website' => 'str?', 'discord' => 'str?', 'country' => 'str?', 'country_code' => 'str?', 'member_count' => 'int', 'active_member_count' => 'int',
            'avg_elo' => 'dec', 'total_play_time_minutes' => 'int', 'status' => 'str', 'is_verified' => 'bool', 'first_seen_at' => 'date?', 'last_seen_at' => 'date?', 'created_at' => 'date?', 'updated_at' => 'date?',
        ],
        'ClanMember' => [
            'player' => ['id' => 'int', 'name' => 'str?', 'name_clean' => 'str?', 'name_html' => 'str?', 'country_code' => 'str?', 'elo' => 'num?'], 'role' => 'str|role', 'role_label' => 'str?', 'squad' => '@Ref?', 'joined_at' => 'time', 'left_at' => 'time?', 'is_active' => 'bool',
        ],
        'Map' => [
            'id' => 'int', 'name' => 'str', 'name_clean' => 'str', 'file_id' => 'int?|file_id', 'screenshot_path' => 'str?',
            'stats' => ['servers' => 'int', 'times_played' => 'int', 'time_played_minutes' => 'int', 'peak_players' => 'int', 'last_played_at' => 'time?'], 'first_seen_at' => 'time?', 'last_seen_at' => 'time?',
        ],
    ],

    // Adressen unter /api, die nicht für fremde Programme gedacht sind
    'internal' => [
        'api/heatmap', 'api/heatmap-data', 'api/telegram/webhook', 'api/tracker/{any}', 'api/v1/console/exec', 'api/v1/relay/*', 'api/v1/support/*', 'api/v1/wayback/*',
    ],
];
