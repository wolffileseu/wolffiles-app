<?php

namespace App\Services\Omnibot;

use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Die Wegpunkt-Sammlung auf der Platte (storage/app/omnibot): Ordner wie im GitHub-Repository, dazu das Verzeichnis
 * (waypoint-index.json, rtcw-waypoint-index.json), das allein aus den Dateien entsteht.
 * Wer etwas ändert, tut das in exclusive(); geschrieben wird immer erst daneben und dann umbenannt.
 */
class Library
{
    public const GAMES = ['et', 'rtcw'];

    /** Ordner je Spiel, in der Reihenfolge, in der Omni-Bot sucht. */
    public const FOLDERS = [
        'et' => ['nav', 'incomplete_navs/priority_maps', 'incomplete_navs/with_script', 'incomplete_navs/no_script'],
        'rtcw' => ['nav'],
    ];

    /** Zustand einer Map, vom besten zum schlechtesten. */
    public const STATES = ['complete', 'no_script', 'no_goals', 'incomplete', 'broken'];

    private const FORMAT = 3;

    private static int $depth = 0;

    private array $loaded = [];

    public static function game(?string $game): string
    {
        return strtolower((string) $game) === 'rtcw' ? 'rtcw' : 'et';
    }

    public function root(string $path = ''): string
    {
        return storage_path('app/omnibot'.($path === '' ? '' : '/'.$path));
    }

    /** Nur Namen, die als Map-Dateiname taugen; keine Ordner, nichts Verstecktes. */
    public static function safeName(string $name): bool
    {
        return strlen($name) <= 80 && preg_match('/^[A-Za-z0-9_(\[][A-Za-z0-9_\-.()\[\]+!&^~#@=%\']*\.(way|gm)$/iD', $name) === 1;
    }

    /** „oasis_goals.gm“ => ['oasis', 'goals'] */
    public static function split(string $file): array
    {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $base = strtolower(pathinfo($file, PATHINFO_FILENAME));

        return match (true) {
            $ext === 'way' => [$base, 'way'],
            str_ends_with($base, '_goals') => [substr($base, 0, -6), 'goals'],
            default => [$base, 'gm'],
        };
    }

    /** Kennung wie in Git, damit sie sich mit dem Repository vergleichen lässt. */
    public static function sha(string $data): string
    {
        return sha1('blob '.strlen($data)."\0".$data);
    }

    public static function inspect(string $name, string $data): array
    {
        $role = self::split($name)[1];

        return $role === 'way' ? WayFile::inspect($data) : ScriptFile::inspect($data, $role === 'goals');
    }

    /**
     * Nur einer zur Zeit ändert die Sammlung. Innerhalb eines Laufs darf verschachtelt werden.
     *
     * @template T
     * @param  callable(): T  $fn
     * @return T
     */
    public function exclusive(callable $fn, int $wait = 60): mixed
    {
        if (self::$depth > 0) {
            return $fn();
        }
        is_dir($this->root()) || @mkdir($this->root(), 0775, true);
        $lock = @fopen($this->root('.lock'), 'c');
        if (! $lock) {
            throw new RuntimeException('omnibot/.lock ist nicht beschreibbar');
        }
        try {
            for ($until = microtime(true) + $wait; ! flock($lock, LOCK_EX | LOCK_NB); usleep(100_000)) {
                if (microtime(true) >= $until) {
                    throw new RuntimeException('Die Sammlung wird gerade bearbeitet, bitte später noch einmal.');
                }
            }
            self::$depth++;
            try {
                return $fn();
            } finally {
                self::$depth--;
                flock($lock, LOCK_UN);
            }
        } finally {
            fclose($lock);
        }
    }

    public function write(string $path, string $data): void
    {
        $target = $this->root($path);
        is_dir(dirname($target)) || @mkdir(dirname($target), 0775, true);
        $tmp = $target.'.'.bin2hex(random_bytes(4)).'.tmp';
        if (@file_put_contents($tmp, $data) !== strlen($data) || ! @rename($tmp, $target)) {
            @unlink($tmp);
            throw new RuntimeException("{$path} lässt sich nicht schreiben");
        }
    }

    public function read(string $path): ?string
    {
        $file = $this->root($path);

        return is_file($file) && ! is_link($file) ? file_get_contents($file) : null;
    }

    /** @return array<string, mixed> */
    public function json(string $path): array
    {
        return json_decode((string) $this->read($path), true) ?: [];
    }

    public function writeJson(string $path, array $data): void
    {
        $this->write($path, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
    }

    /** Nimmt eine Datei aus der Sammlung, hebt sie aber unter backup/ auf. */
    public function retire(string $path, string $stamp): void
    {
        $target = $this->root("backup/{$stamp}/{$path}");
        is_dir(dirname($target)) || @mkdir(dirname($target), 0775, true);
        if (! @rename($this->root($path), $target)) {
            throw new RuntimeException("{$path} lässt sich nicht sichern");
        }
    }

    /** Alle Wegpunkt-Dateien eines Spiels: „et/nav/oasis.way“ … */
    public function files(string $game): array
    {
        $out = [];
        foreach (self::FOLDERS[$game] as $folder) {
            foreach (is_dir($this->root("{$game}/{$folder}")) ? scandir($this->root("{$game}/{$folder}")) : [] as $name) {
                if (self::safeName($name)) {
                    $out[] = "{$game}/{$folder}/{$name}";
                }
            }
        }

        return $out;
    }

    /** Dateien einer Map in nav, gleich welche Groß- und Kleinschreibung: Name => Pfad. */
    public function filesOf(string $game, string $map): array
    {
        $out = [];
        foreach ($this->files($game) as $path) {
            if (str_starts_with($path, "{$game}/nav/") && self::split(basename($path))[0] === $map) {
                $out[basename($path)] = $path;
            }
        }

        return $out;
    }

    // ---- Verzeichnis ----

    private function indexFile(string $game): string
    {
        return $game === 'rtcw' ? 'rtcw-waypoint-index.json' : 'waypoint-index.json';
    }

    /** @return array{maps: array<string, array>, version: string, last_sync: ?string, commit: ?string} maps nach Name */
    public function index(string $game): array
    {
        $file = $this->root($this->indexFile($game));
        clearstatcache(true, $file);
        $stamp = is_file($file) ? filemtime($file).'-'.fileinode($file) : '0';
        if (($this->loaded[$game]['version'] ?? null) !== $stamp) {
            $data = $this->json($this->indexFile($game));
            // Ein Verzeichnis der früheren Fassung kennt die Zustände nicht
            if (($data['format'] ?? 0) !== self::FORMAT && $this->files($game)) {
                try {
                    $data = $this->rebuild($game); // einmal nach dem Update, rund 3 Sekunden
                } catch (Throwable $e) {
                    Log::warning("Omnibot: Verzeichnis {$game}: {$e->getMessage()}");
                }
                clearstatcache(true, $file);
                $stamp = is_file($file) ? filemtime($file).'-'.fileinode($file) : '0';
            }
            $maps = ($data['format'] ?? 0) === self::FORMAT ? $data['maps'] : [];
            $this->loaded[$game] = ['maps' => array_column($maps, null, 'name'), 'version' => $stamp, 'last_sync' => $data['last_sync'] ?? null, 'commit' => $data['commit'] ?? null];
        }

        return $this->loaded[$game];
    }

    public function find(string $game, string $map): ?array
    {
        return $this->index($game)['maps'][strtolower($map)] ?? null;
    }

    /**
     * Baut das Verzeichnis neu. Was eine Datei enthält, merkt sich inspections.json nach ihrer Kennung:
     * gelesen werden nur neue Inhalte.
     */
    public function rebuild(string $game): array
    {
        return $this->exclusive(function () use ($game) {
            $known = $this->json("inspections-{$game}.json");
            $known = ($known['format'] ?? 0) === self::FORMAT ? $known['files'] : [];
            $seen = $groups = [];
            foreach ($this->files($game) as $path) {
                $data = (string) $this->read($path);
                $sha = self::sha($data);
                [$map, $role] = self::split(basename($path));
                $seen[$sha.$role] = $known[$sha.$role] ?? self::inspect(basename($path), $data);
                $folder = substr(dirname($path), strlen($game) + 1);
                $groups[$map][$folder][$role][] = ['path' => $path, 'size' => strlen($data)] + $seen[$sha.$role];
            }
            $manifest = $this->json('manifest.json');
            $maps = [];
            foreach ($groups as $map => $folders) {
                $maps[] = $this->entry($game, (string) $map, $folders, $manifest);
            }
            usort($maps, fn ($a, $b) => strnatcmp($a['name'], $b['name']));
            $this->writeJson("inspections-{$game}.json", ['format' => self::FORMAT, 'files' => $seen]);
            $index = ['format' => self::FORMAT, 'maps' => $maps, 'last_sync' => $manifest['synced_at'] ?? null, 'commit' => $manifest['commit'] ?? null];
            $this->writeJson($this->indexFile($game), $index);
            unset($this->loaded[$game]);

            return $index;
        });
    }

    private function entry(string $game, string $map, array $folders, array $manifest): array
    {
        $order = array_values(array_filter(self::FOLDERS[$game], fn ($f) => isset($folders[$f])));
        $good = [];
        foreach ($order as $f) {
            $ok = array_values(array_filter($folders[$f]['way'] ?? [], fn ($w) => $w['ok']));
            $ok && $good[$f] = $ok[0]['saved'] ?? '';
        }
        // Der erste Ordner mit brauchbaren Wegen zählt (sonst der erste überhaupt), es sei denn, ein anderer hat neuere
        $folder = array_key_first($good) ?? $order[0];
        foreach ($good as $f => $saved) {
            if ($good[$folder] !== '' && $saved > $good[$folder]) {
                $folder = $f;
            }
        }
        // Dieselben oder neuere Wegpunkte liegen bei den unfertigen: dann sind sie es auch in nav (wie index/ im Repository)
        $unfinished = $folder !== 'nav' || array_filter($good, fn ($saved, $f) => $f !== 'nav' && $saved >= $good['nav'], ARRAY_FILTER_USE_BOTH);

        $use = [];
        $broken = [];
        // Jede der drei Dateien sucht Omni-Bot für sich: was hier fehlt, kommt aus dem nächsten Ordner
        $roles = $folders[$folder];
        if ($good) {
            foreach ($order as $f) {
                foreach (array_diff_key($folders[$f], $roles) as $role => $variants) {
                    in_array(true, array_column($variants, 'ok'), true) && $roles[$role] = $variants;
                }
            }
        }
        foreach ($roles as $role => $variants) {
            foreach ($variants as $v) { // Groß- und Kleinschreibung: eine heile Datei genügt
                $v['ok'] ? $use[$role] ??= $v : $broken[basename($v['path'])] = $v['error'];
            }
            if (isset($use[$role])) {
                $broken = array_filter($broken, fn ($name) => self::split($name)[1] !== $role, ARRAY_FILTER_USE_KEY);
            }
        }
        $way = $use['way'] ?? null;
        $goals = $use['goals']['goals'] ?? 0;
        $state = match (true) {
            ! $way => 'broken',
            $goals === 0 => 'no_goals',
            (bool) $unfinished => 'incomplete',
            ! isset($use['gm']) => 'no_script',
            default => 'complete',
        };
        $paths = $way ? array_column($use, 'path') : array_merge(...array_values(array_map(fn ($v) => array_column($v, 'path'), $folders[$folder])));
        $git = array_values(array_filter(array_map(fn ($p) => $manifest['history'][$p] ?? null, $paths)));

        return array_filter([
            'name' => $map,
            'label' => $way ? pathinfo($way['path'], PATHINFO_FILENAME) : $map,
            'state' => $state,
            'folder' => $folder,
            'files' => array_map('basename', $way ? $paths : []),
            'paths' => $way ? $paths : [],
            'size' => array_sum(array_column($use, 'size')),
            'nodes' => $way['nodes'] ?? 0,
            'links' => $way['links'] ?? 0,
            'goals' => $goals,
            'version' => $way['version'] ?? null,
            // Wann der Wegpunkt-Autor zuletzt gespeichert hat; sonst der Tag im Repository
            'date' => $way['saved'] ?? ($git ? max(array_column($git, 'date')) : null),
            'origin' => $git ? $git[0]['origin'] : (array_intersect_key($manifest['files'] ?? [], array_flip($paths)) ? 'github' : 'upload'),
            'published' => (bool) array_intersect_key($manifest['files'] ?? [], array_flip($paths)),
            'broken' => $broken,
        ], fn ($v) => $v !== null && $v !== []);
    }

    // ---- Downloads ----

    /**
     * Zip zum Entpacken in den Ordner omni-bot. Einzelne Maps liegen immer in nav: dort sucht jede Fassung zuerst.
     *
     * @param  list<array>  $maps  Einträge des Verzeichnisses
     */
    public function zip(string $game, array $maps, array $missing = []): string
    {
        $files = [];
        foreach ($maps as $map) {
            foreach ($map['paths'] ?? [] as $path) {
                $files["{$game}/nav/".basename($path)] = $this->read($path);
            }
        }

        return $this->pack(array_filter($files, 'is_string'), Readme::text($game, $maps, $missing));
    }

    /** Die ganze Sammlung ohne kaputte Dateien; bleibt liegen, bis sich das Verzeichnis ändert. */
    public function fullZip(string $game): ?string
    {
        $index = $this->index($game);
        if (! array_filter($index['maps'], fn ($m) => $m['state'] !== 'broken')) {
            return null;
        }
        $target = $this->root("cache/{$game}-{$index['version']}.zip");
        if (is_file($target)) {
            return $target;
        }

        return $this->exclusive(function () use ($game, $target, $index) {
            if (is_file($target)) {
                return $target;
            }
            $known = $this->json("inspections-{$game}.json")['files'] ?? [];
            $files = [];
            foreach ($this->files($game) as $path) {
                $data = (string) $this->read($path);
                if ($known[self::sha($data).self::split(basename($path))[1]]['ok'] ?? false) {
                    $files[$path] = $data;
                }
            }
            $tmp = $this->pack($files, Readme::text($game, array_values($index['maps'])));
            is_dir(dirname($target)) || @mkdir(dirname($target), 0775, true);
            // Alte Fassungen erst nach einer Stunde löschen: jemand lädt sie vielleicht gerade
            // … und was ein abgebrochener Download liegen ließ
            foreach ([...glob($this->root("cache/{$game}-*.zip")) ?: [], ...glob($this->root('cache/zip*')) ?: []] as $old) {
                filemtime($old) < time() - 3600 && @unlink($old);
            }
            if (! @rename($tmp, $target)) {
                throw new RuntimeException('Archiv lässt sich nicht speichern');
            }

            return $target;
        });
    }

    /** @param array<string, string> $files Pfad im Zip => Inhalt */
    private function pack(array $files, string $readme): string
    {
        $dir = $this->root('cache');
        is_dir($dir) || @mkdir($dir, 0775, true);
        $tmp = tempnam($dir, 'zip'); // eigener Name je Anfrage
        $zip = new ZipArchive;
        if ($tmp === false || $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Archiv lässt sich nicht anlegen');
        }
        $zip->addFromString('WOLFFILES-README.txt', $readme);
        foreach ($files as $path => $data) {
            $zip->addFromString($path, $data);
        }
        if (! $zip->close()) {
            @unlink($tmp);
            throw new RuntimeException('Archiv lässt sich nicht schreiben');
        }
        @chmod($tmp, 0664);

        return $tmp;
    }
}
