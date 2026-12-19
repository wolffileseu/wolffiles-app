<?php

declare(strict_types=1);

namespace App\Console\Web\Gateways;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Live tracker data for the console.
 *
 * In "db" mode this reads tracker_servers directly. In "api" mode it goes
 * through the same /api/v1/tracker/* endpoints the Discord bot uses, so the
 * shape of that data stays defined in exactly one place.
 */
final class TrackerGateway
{
    /** @return list<array<string, mixed>> */
    public function servers(?string $game = null): array
    {
        $rows = $this->cached('servers', fn () => $this->fetchServers());

        if ($game === null || $game === '') {
            return $rows;
        }

        $game = mb_strtoupper($game);

        return array_values(array_filter(
            $rows,
            static fn (array $r): bool => mb_strtoupper((string) ($r['game'] ?? '')) === $game
        ));
    }

    public function server(int|string $key): ?array
    {
        $rows = $this->servers();

        if (ctype_digit((string) $key)) {
            return $rows[((int) $key) - 1] ?? null;
        }

        $needle = mb_strtolower((string) $key);

        foreach ($rows as $row) {
            if (str_starts_with(mb_strtolower((string) $row['address']), $needle)
                || str_contains(mb_strtolower((string) $row['name']), $needle)) {
                return $row;
            }
        }

        return null;
    }

    public function player(string $name): ?array
    {
        $name = trim($name);

        if ($name === '') {
            return null;
        }

        return $this->cached('player:'.mb_strtolower($name), function () use ($name) {
            if (config('console.tracker.mode') !== 'db') {
                return $this->get('/api/v1/tracker/players', ['search' => $name, 'limit' => 1])[0] ?? null;
            }

            $p = config('console.tracker.players');

            if (! Schema::hasTable($p['table'])) {
                return null;
            }

            $row = DB::table($p['table'])
                ->where($p['bot'], false)
                ->where(function ($q) use ($p, $name): void {
                    $q->where($p['name'], $name)
                        ->orWhere($p['display'], $name)
                        ->orWhere($p['name'], 'like', $name.'%')
                        ->orWhere($p['name'], 'like', '%'.$name.'%');
                })
                ->orderByRaw('CASE WHEN '.$p['name'].' = ? THEN 0 ELSE 1 END', [$name])
                ->orderByDesc($p['minutes'])
                ->first();

            if ($row === null) {
                return null;
            }

            $kills = (int) ($row->{$p['kills']} ?? 0);
            $deaths = (int) ($row->{$p['deaths']} ?? 0);
            $minutes = (int) ($row->{$p['minutes']} ?? 0);

            return [
                'id' => $row->{$p['key']},
                'name' => $this->clean((string) ($row->{$p['display']} ?: $row->{$p['name']})),
                'elo' => (int) ($row->{$p['elo']} ?? 0),
                'elo_peak' => (int) ($row->{$p['elo_peak']} ?? 0),
                'kills' => $kills,
                'deaths' => $deaths,
                'kd' => $deaths > 0 ? round($kills / $deaths, 2) : (float) $kills,
                'hours' => (int) round($minutes / 60),
                'sessions' => (int) ($row->{$p['sessions']} ?? 0),
                'level' => (int) ($row->{$p['level']} ?? 0),
                'xp' => (int) ($row->{$p['xp']} ?? 0),
                'country' => $row->{$p['country']} ?? null,
                'verified' => (bool) ($row->{$p['verified']} ?? false),
                'last_seen' => $this->ago($row->{$p['last_seen']} ?? null),
            ];
        });
    }

    /** @return list<array<string, mixed>> */
    public function top(string $by = 'elo', int $limit = 15): array
    {
        $by = in_array($by, ['elo', 'rank', 'kills', 'time'], true) ? $by : 'elo';

        return $this->cached("top:$by:$limit", function () use ($by, $limit) {
            if (config('console.tracker.mode') !== 'db') {
                return $this->get('/api/v1/tracker/leaderboard', ['sort' => $by, 'limit' => $limit]);
            }

            $p = config('console.tracker.players');
            $r = config('console.tracker.rankings');

            // "rank" uses the precomputed 30-day table, everything else the
            // lifetime totals on the player row.
            if ($by === 'rank' && Schema::hasTable($r['table'])) {
                $rows = DB::table($r['table'].' as r')
                    ->join($p['table'].' as p', 'p.'.$p['key'], '=', 'r.'.$r['player'])
                    ->where('p.'.$p['bot'], false)
                    ->orderBy('r.'.$r['rank'])
                    ->limit($limit)
                    ->get([
                        'p.'.$p['display'].' as display',
                        'p.'.$p['name'].' as name',
                        'r.'.$r['elo'].' as elo',
                        'r.'.$r['minutes'].' as minutes',
                        'r.'.$r['kills'].' as kills',
                        'r.'.$r['rank'].' as rank',
                    ]);

                return $rows->map(fn ($x): array => [
                    'name' => $this->clean((string) ($x->display ?: $x->name)),
                    'value' => (int) $x->elo,
                    'hours' => (int) round(((int) $x->minutes) / 60),
                ])->all();
            }

            $column = match ($by) {
                'kills' => $p['kills'],
                'time' => $p['minutes'],
                default => $p['elo'],
            };

            $min = config('console.tracker.top');

            $rows = DB::table($p['table'])
                ->where($p['bot'], false)
                ->whereNotNull($column)
                ->where($column, '>', 0)
                // Without a floor the board fills with one-session accounts
                // and bots that never lost a rated game.
                ->when($by === 'elo' && ($min['min_elo_games'] ?? 0) > 0,
                    fn ($q) => $q->where($p['elo_games'], '>=', $min['min_elo_games']))
                ->when(($min['min_minutes'] ?? 0) > 0,
                    fn ($q) => $q->where($p['minutes'], '>=', $min['min_minutes']))
                ->orderByDesc($column)
                ->orderByDesc($p['minutes'])
                ->limit($limit)
                ->get();

            return $rows->map(fn ($x): array => [
                'name' => $this->clean((string) ($x->{$p['display']} ?: $x->{$p['name']})),
                'value' => (int) ($x->{$column} ?? 0),
                'hours' => (int) round(((int) ($x->{$p['minutes']} ?? 0)) / 60),
            ])->all();
        });
    }

    /** @return list<array<string, mixed>> */
    public function weaponStats(int|string $playerId): array
    {
        return $this->cached('weapons:'.$playerId, function () use ($playerId) {
            if (config('console.tracker.mode') !== 'db') {
                return $this->get("/api/v1/tracker/players/{$playerId}/weapons");
            }

            $w = config('console.tracker.weapons');

            if (! Schema::hasTable($w['table'])) {
                return [];
            }

            $rows = DB::table($w['table'])
                ->where($w['player'], $playerId)
                ->where($w['shots'], '>', 0)
                ->orderByDesc($w['shots'])
                ->limit(12)
                ->get();

            return $rows->map(function ($x) use ($w): array {
                $hits = (int) ($x->{$w['hits']} ?? 0);
                $shots = (int) ($x->{$w['shots']} ?? 0);
                $bp = $x->{$w['accuracy_bp']} ?? null;

                $bit = (int) $x->{$w['bit']};

                return [
                    'weapon' => $this->weaponName($bit, $w),
                    'hits' => $hits,
                    'shots' => $shots,
                    'kills' => (int) ($x->{$w['kills']} ?? 0),
                    'headshots' => (int) ($x->{$w['headshots']} ?? 0),
                    'accuracy' => $bp !== null
                        ? round(((int) $bp) / 100, 1)
                        : ($shots > 0 ? round($hits / $shots * 100, 1) : 0.0),
                ];
            })->all();
        });
    }

    public function map(string $name): ?array
    {
        return $this->cached('map:'.mb_strtolower($name), function () use ($name) {
            if (config('console.tracker.mode') !== 'db') {
                return $this->get('/api/v1/tracker/maps/'.rawurlencode($name)) ?: null;
            }

            $m = config('console.tracker.maps');

            if (! Schema::hasTable($m['table'])) {
                return null;
            }

            $row = DB::table($m['table'])
                ->where($m['name'], $name)
                ->orWhere($m['name_raw'], $name)
                ->orWhere($m['name'], 'like', $name.'%')
                ->first();

            if ($row === null) {
                return null;
            }

            return [
                'name' => (string) ($row->{$m['name']} ?: $row->{$m['name_raw']}),
                'servers' => (int) ($row->{$m['servers']} ?? 0),
                'hours' => (int) round(((int) ($row->{$m['minutes']} ?? 0)) / 60),
                'players' => (int) ($row->{$m['players']} ?? 0),
                'sessions' => (int) ($row->{$m['sessions']} ?? 0),
                'peak' => (int) ($row->{$m['peak']} ?? 0),
                'last_seen' => $this->ago($row->{$m['last_seen']} ?? null),
                'screenshot' => $row->{$m['screenshot']} ?? null,
            ];
        });
    }

    /**
     * WeaponRegistry is the single source of truth for bit to name. The
     * config list is only a fallback for installs without that service.
     */
    private function weaponName(int $bit, array $config): string
    {
        if (class_exists(\App\Services\Tracker\WeaponRegistry::class)) {
            $name = \App\Services\Tracker\WeaponRegistry::name($bit);

            if ($name !== '') {
                return $name;
            }
        }

        return $config['names'][$bit] ?? ('Weapon '.$bit);
    }

    private function ago(mixed $value): ?string
    {
        if (empty($value)) {
            return null;
        }

        try {
            return \Illuminate\Support\Carbon::parse($value)->diffForHumans();
        } catch (Throwable) {
            return null;
        }
    }

    /** @return list<array<string, mixed>> */
    private function fetchServers(): array
    {
        return config('console.tracker.mode') === 'db'
            ? $this->serversFromDatabase()
            : $this->serversFromApi();
    }

    /** @return list<array<string, mixed>> */
    private function serversFromDatabase(): array
    {
        $s = config('console.tracker.servers');

        if (! Schema::hasTable($s['table'])) {
            return [];
        }

        $labels = $this->gameLabels();

        $rows = DB::table($s['table'])
            ->where($s['online'], true)
            ->orderByDesc($s['players'])
            ->orderBy($s['name'])
            ->limit($s['limit'])
            ->get();

        return $rows->map(function ($r) use ($s, $labels): array {
            $name = (string) ($r->{$s['name']} ?? '');

            if ($name === '') {
                $name = (string) ($r->{$s['name_fallback']} ?? 'unknown');
            }

            $game = $labels[$r->{$s['game']} ?? null] ?? null;

            return [
                'name' => $this->clean($name),
                'address' => ($r->{$s['ip']} ?? '').':'.($r->{$s['port']} ?? ''),
                'map' => $this->clean((string) ($r->{$s['map']} ?? ''), '_'),
                'players' => (int) ($r->{$s['players']} ?? 0),
                'max' => (int) ($r->{$s['max']} ?? 0),
                'bots' => (int) ($r->{$s['bots']} ?? 0),
                'mod' => $this->clean((string) ($r->{$s['mod']} ?? '')),
                'game' => $game['family'] ?? 'ET',
                'engine' => $game['label'] ?? '',
                'ping' => $r->{$s['ping']} ?? null,
                'country' => $r->{$s['country']} ?? null,
            ];
        })->all();
    }

    /**
     * game_id => ['label' => 'ET 2.60b', 'family' => 'ET'].
     *
     * The family comes from the slug: anything starting with rtcw is RtCW,
     * everything else falls back to ET. That keeps "servers rtcw" working
     * across all ten engine revisions without a second lookup table.
     *
     * @return array<int|string, array{label: string, family: string}>
     */
    private function gameLabels(): array
    {
        $g = config('console.tracker.games');

        return Cache::remember('wolfdos:tracker:games', 3600, function () use ($g): array {
            if (! Schema::hasTable($g['table'])) {
                return [];
            }

            $rows = DB::table($g['table'])->get();
            $map = [];

            foreach ($rows as $row) {
                $slug = mb_strtolower((string) ($row->{$g['family_source']} ?? ''));
                $family = $g['default_family'];

                foreach ($g['families'] as $prefix => $name) {
                    if (str_starts_with($slug, $prefix)) {
                        $family = $name;

                        break;
                    }
                }

                $label = trim((string) ($row->{$g['label']} ?? ''));

                $map[$row->{$g['key']}] = [
                    'label' => $label !== '' ? $label : $family,
                    'family' => $family,
                ];
            }

            return $map;
        });
    }

    /** @return list<array<string, mixed>> */
    private function serversFromApi(): array
    {
        $rows = $this->get('/api/v1/tracker/servers', ['online' => 1]);

        return array_map(static function (array $r): array {
            return [
                'name' => $r['hostname_clean'] ?? $r['hostname'] ?? $r['name'] ?? 'unknown',
                'address' => $r['address'] ?? (($r['ip'] ?? '').':'.($r['port'] ?? '')),
                'map' => $r['current_map'] ?? $r['map'] ?? '',
                'players' => (int) ($r['current_players'] ?? $r['players'] ?? 0),
                'max' => (int) ($r['max_players'] ?? 0),
                'bots' => (int) ($r['bot_count'] ?? 0),
                'mod' => $r['mod_name'] ?? $r['mod'] ?? '',
                'game' => mb_strtoupper((string) ($r['game'] ?? 'ET')),
                'engine' => $r['engine_display'] ?? '',
                'ping' => $r['latency_ms'] ?? null,
                'country' => $r['country_code'] ?? null,
            ];
        }, $rows);
    }

    /**
     * Server names arrive with padding, colour codes and decorative
     * underscores. Strip what would break the column layout.
     */
    private function clean(string $value, string $trimExtra = ''): string
    {
        // Quake colour codes
        $value = preg_replace('/\^[0-9a-zA-Z]/', '', $value) ?? $value;
        // Anything outside printable ASCII breaks the fixed column grid
        $value = preg_replace('/[^\x20-\x7E]/', '', $value) ?? $value;
        $value = preg_replace('/\s+/', ' ', $value) ?? $value;
        $value = trim($value);

        if ($trimExtra !== '') {
            $value = trim($value, $trimExtra);
        }

        return $value;
    }

    private function get(string $path, array $query = []): array
    {
        try {
            $response = Http::baseUrl(rtrim((string) config('console.tracker.base_url'), '/'))
                ->timeout((int) config('console.tracker.timeout', 4))
                ->acceptJson()
                ->get($path, $query);

            if ($response->failed()) {
                return [];
            }

            $json = $response->json();

            return is_array($json['data'] ?? null) ? $json['data'] : (is_array($json) ? $json : []);
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    private function cached(string $key, callable $resolver): mixed
    {
        try {
            return Cache::remember(
                'wolfdos:tracker:'.$key,
                (int) config('console.tracker.cache_ttl', 20),
                $resolver
            );
        } catch (Throwable $e) {
            report($e);

            return $resolver();
        }
    }
}
