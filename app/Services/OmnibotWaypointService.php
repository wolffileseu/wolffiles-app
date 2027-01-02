<?php

namespace App\Services;

use App\Models\File;
use App\Models\OmnibotSubmission;
use App\Services\Omnibot\GitHub;
use App\Services\Omnibot\Library;
use App\Services\Omnibot\ScriptFile;
use App\Services\Omnibot\StaleRepository;
use App\Services\Omnibot\WayFile;
use App\Support\WaypointFiles;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Weg der Wegpunkte: Upload => geprüft und als Vorlage gemerkt (omnibot_submissions) => Admin gibt frei =>
 * Commit auf GitHub und Kopie in der Sammlung. Umgekehrt holt sync() Änderungen von GitHub.
 * Ohne Freigabe geht nichts nach draußen, und nichts wird gelöscht, ohne unter backup/ zu liegen.
 */
class OmnibotWaypointService
{
    /** Größere Archive werden nicht durchsucht. */
    private const MAX_ARCHIVE = 1024 * 1024 * 1024;

    /** So viel liest ein Lauf höchstens aus einem Archiv; die ganze Sammlung hat rund 95 MB. */
    private const MAX_CONTENT = 300 * 1024 * 1024;

    /** So viele Maps gehen höchstens in einen Commit (je Datei eine Anfrage an GitHub). */
    public const MAX_APPROVE = 20;

    /** Dateien in nav je Spiel, solange ein Lauf viele Maps vergleicht: [Spiel => [Map => [Name => Pfad]]] */
    private ?array $nav = null;

    public function __construct(private Library $library, private GitHub $github) {}

    // ---- Uploads durchsuchen ----

    /**
     * new = neue Maps, pending = andere Fassung bekannter Maps.
     *
     * @return array<'new'|'existing'|'pending'|'older'|'invalid'|'errors', list<string>>
     */
    public function scanFile(File $file): array
    {
        $results = array_fill_keys(['new', 'existing', 'pending', 'older', 'invalid', 'errors'], []);
        $metadata = (array) $file->extracted_metadata;
        if (! in_array(strtolower((string) $file->file_extension), ['zip', 'pk3', 'rar', '7z'], true) || (! empty($metadata['file_list']) && ! WaypointFiles::read($metadata))) {
            return $results;
        }
        $tmp = null;
        $archive = null;
        try {
            if ($file->file_size > self::MAX_ARCHIVE) {
                throw new RuntimeException('Archiv ist zu groß');
            }
            $tmp = $this->fetchArchive($file);
            $archive = new ArchiveHelper($tmp);
            if (! $archive->open()) {
                throw new RuntimeException('Archiv lässt sich nicht öffnen');
            }
            $game = Library::game($file->game);
            $total = 0;
            foreach ($this->group($archive->listEntries()) as $map => $entries) {
                $files = [];
                foreach ($entries as $entry) {
                    $max = str_ends_with(strtolower($entry['name']), '.way') ? WayFile::MAX_BYTES : ScriptFile::MAX_BYTES;
                    // Eins mehr als erlaubt genügt, um „zu groß“ zu erkennen
                    $data = $entry['size'] > $max ? str_repeat(' ', $max + 1) : $archive->getFromName($entry['name'], $max + 1);
                    if (($total += strlen((string) $data)) > self::MAX_CONTENT) {
                        throw new RuntimeException('Zu viel Inhalt im Archiv, nicht alle Maps geprüft');
                    }
                    if ($data !== null) {
                        $files[basename(str_replace('\\', '/', $entry['name']))] = $data;
                    }
                }
                $results[$this->stage($game, (string) $map, $files, $file->id)][] = (string) $map;
            }
        } catch (Throwable $e) {
            $results['errors'][] = GitHub::clean($e->getMessage());
            Log::error("Omnibot: Upload {$file->id} nicht durchsucht: ".GitHub::clean($e->getMessage()));
        } finally {
            $archive?->close();
            $tmp && @unlink($tmp);
        }

        return $results;
    }

    private function fetchArchive(File $file): string
    {
        $stream = Storage::disk('s3')->readStream($file->file_path);
        if (! $stream) {
            throw new RuntimeException('Datei fehlt im Speicher');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'ob_scan_');
        $out = fopen($tmp, 'w');
        stream_copy_to_stream($stream, $out);
        fclose($out);
        fclose($stream);

        return $tmp;
    }

    /** Je Map ihre .way und die Skripte aus demselben Ordner; gibt es sie mehrfach, zählt der Ordner nav vor unfertigen. */
    private function group(array $entries): array
    {
        $folders = [];
        foreach ($entries as $entry) {
            $path = str_replace('\\', '/', $entry['name']);
            if (! preg_match('/\.(way|gm)$/i', $path)) {
                continue;
            }
            [$map, $role] = Library::split(basename($path));
            if ($map !== '' && ! preg_match('/^(goal_|gui|docs|weapon_)|_(test|stuckages)$/', $map)) {
                $folders[$map][strtolower(dirname($path))][$role] ??= $entry;
            }
        }
        $out = [];
        foreach ($folders as $map => $byFolder) {
            $byFolder = array_filter($byFolder, fn ($f) => isset($f['way']));
            uksort($byFolder, fn ($a, $b) => str_contains($a, 'incomplete') <=> str_contains($b, 'incomplete'));
            if ($byFolder) {
                $out[$map] = array_values(reset($byFolder));
            }
        }

        return $out;
    }

    /** Alle freigegebenen Uploads mit Wegpunkten. */
    public function scanAll(?callable $progress = null): array
    {
        $total = [];
        $ids = DB::table('file_waypoints')->distinct()->orderBy('file_id')->pluck('file_id');
        foreach ($ids as $id) {
            $file = File::approved()->find($id);
            $file && $total = array_merge_recursive($total, $this->scanFile($file));
            $file && $progress && $progress($file);
        }

        return $total + array_fill_keys(['new', 'existing', 'pending', 'older', 'invalid', 'errors'], []);
    }

    /**
     * Prüft die Dateien einer Map und legt sie dem Admin vor, wenn sie etwas Neues bringen.
     *
     * @param  array<string, string>  $files  Name => Inhalt
     * @return string new, pending, existing, older oder invalid
     */
    public function stage(string $game, string $map, array $files, ?int $fileId = null, bool $local = false): string
    {
        ksort($files);
        $safe = array_filter($files, fn ($name) => Library::safeName($name), ARRAY_FILTER_USE_KEY);
        $checked = [];
        foreach ($safe as $name => $data) {
            $checked[$name] = Library::inspect($name, $data);
        }
        $role = fn (string $name) => Library::split($name)[1];
        $wayName = collect($checked)->keys()->first(fn ($n) => $role($n) === 'way');
        $way = $wayName ? $checked[$wayName] : null;
        $good = array_filter($safe, fn ($name) => $checked[$name]['ok'], ARRAY_FILTER_USE_KEY);
        $goals = (int) collect($checked)->max('goals');
        $valid = (bool) ($way['ok'] ?? false);

        $kind = $local ? 'local' : 'new';
        $current = $this->current($game, $map, $local);
        if ($valid && $current) {
            $same = true;
            $now = [];
            foreach ($current as $name => $data) {
                $now[$role($name)][] = ['data' => $data] + Library::inspect($name, $data);
            }
            foreach ($good as $name => $data) {
                $same = $same && collect($now[$role($name)] ?? [])->contains(fn ($c) => $c['data'] === $data
                    || ($role($name) !== 'way' && ScriptFile::normalize($c['data']) === ScriptFile::normalize($data)));
            }
            if ($same) {
                return 'existing';
            }
            $nowWay = collect($now['way'] ?? [])->firstWhere('ok', true);
            $nowGoals = (int) collect($now['goals'] ?? [])->max('goals');
            if (! $local && $nowWay && $nowWay['saved'] && $way['saved'] && $way['saved'] < $nowWay['saved'] && ($nowGoals > 0 || $goals === 0)) {
                return 'older';
            }
            $kind = $local ? 'local' : ($nowWay ? 'update' : 'repair');
        }

        $hash = sha1(implode("\n", array_map(fn ($n) => $n.' '.Library::sha($files[$n]), array_keys($files))));
        // Ein unbrauchbarer Name wird nur lesbar gemacht, nie als Pfad benutzt
        $key = ['game' => $game, 'map' => substr(preg_replace('/[^\x21-\x7e]/', '_', $map), 0, 100), 'hash' => $hash];
        $known = OmnibotSubmission::where($key)->first();
        if (! $known) {
            $report = ['goals' => $goals, 'errors' => array_filter(array_map(fn ($c) => $c['error'], $checked)), 'warnings' => array_filter(array_map(fn ($c) => $c['warnings'] ?? [], $checked))]
                + ($way ? array_intersect_key($way, array_flip(['version', 'nodes', 'links', 'saved'])) : []);
            foreach (array_diff_key($files, $safe) as $name => $_) {
                $report['errors'][mb_scrub(substr((string) $name, 0, 100), 'UTF-8')] = 'name';
            }
            DB::transaction(function () use ($key, $kind, $valid, $fileId, $good, $report) {
                $s = OmnibotSubmission::create($key + ['kind' => $kind, 'status' => $valid ? 'pending' : 'invalid', 'file_id' => $fileId, 'report' => $report,
                    'files' => array_map(fn ($n) => ['name' => $n, 'sha' => Library::sha($good[$n]), 'size' => strlen($good[$n])], array_keys($good))]);
                foreach ($good as $name => $data) {
                    $this->library->write($s->folder().'/'.$name, $data);
                }
            });
        }

        return match (true) {
            ! $valid => 'invalid',
            $known && ! in_array($known->status, OmnibotSubmission::OPEN, true) => 'existing',
            $kind === 'new' => 'new',
            default => 'pending',
        };
    }

    /** Was die Sammlung zu einer Map hat: Name => Inhalt. $published = nur, was auch auf GitHub liegt. */
    public function current(string $game, string $map, bool $published = false): array
    {
        $paths = $this->navFiles($game)[$map] ?? [];
        if (! $paths && ($entry = $this->library->find($game, $map)) && $entry['folder'] !== 'nav') {
            foreach ($entry['paths'] ?? [] as $path) {
                $paths[basename($path)] = $path;
            }
        }
        if ($published) {
            $paths = array_intersect($paths, array_keys($this->manifest()['files']));
        }

        return array_filter(array_map(fn ($p) => $this->library->read($p), $paths), 'is_string');
    }

    private function navFiles(string $game): array
    {
        if (! isset($this->nav[$game])) {
            $this->nav[$game] = [];
            foreach ($this->library->files($game) as $path) {
                if (str_starts_with($path, "{$game}/nav/")) {
                    $this->nav[$game][Library::split(basename($path))[0]][basename($path)] = $path;
                }
            }
        }

        return $this->nav[$game];
    }

    private function manifest(): array
    {
        return $this->library->json('manifest.json') + ['commit' => null, 'files' => [], 'history' => [], 'synced_at' => null];
    }

    // ---- Entscheidung des Admins ----

    /**
     * Veröffentlicht Vorlagen mit einem Commit. Scheitert GitHub, bleiben sie als „failed“ stehen und werden beim Abgleich wieder versucht.
     *
     * @return string|null Fehlertext, null = veröffentlicht
     */
    public function approve(array $ids, ?int $userId = null): ?string
    {
        return $this->library->exclusive(function () use ($ids, $userId) {
            $this->nav = null;
            $submissions = OmnibotSubmission::whereIn('id', $ids)->whereIn('status', OmnibotSubmission::OPEN)->orderBy('id')->limit(self::MAX_APPROVE)->get();
            if ($submissions->isEmpty()) {
                return null;
            }
            if ($twice = $submissions->duplicates(fn ($s) => $s->game.'/'.$s->map)->first()) {
                return "{$twice}: bitte nur eine Fassung auswählen.";
            }
            $manifest = $this->manifest();
            $write = $delete = $paths = [];
            foreach ($submissions as $s) {
                try {
                    [$w, $d] = $this->plan($s);
                } catch (RuntimeException $e) {
                    return "{$s->map}: {$e->getMessage()}";
                }
                $write += $w;
                $delete = [...$delete, ...$d];
                $paths[$s->id] = [...array_keys($w), ...$d];
            }
            // Was schon genauso auf GitHub liegt, braucht keinen Commit
            $push = array_filter($write, fn ($data, $path) => ($manifest['files'][$path] ?? null) !== Library::sha($data), ARRAY_FILTER_USE_BOTH);
            $names = $submissions->map(fn ($s) => $s->map)->implode(', ');
            $decided = ['decided_at' => now()] + ($userId ? ['decided_by' => $userId] : []);
            try {
                $commit = $push || $delete ? $this->github->publish($push, $delete, $manifest['files'], mb_strimwidth(($submissions->contains(fn ($s) => ! in_array($s->kind, ['new', 'local'], true)) ? 'Update' : 'Add').' '.$submissions->pluck('game')->unique()->implode('/')." waypoints: {$names}", 0, 200, '…')) : $manifest['commit'];
            } catch (Throwable $e) {
                $error = GitHub::clean($e->getMessage());
                foreach ($submissions as $s) {
                    // Der Stand bei der Freigabe: hat er sich bis zum nächsten Versuch geändert, muss wieder ein Mensch hinsehen
                    $base = array_intersect_key($manifest['files'], array_flip($paths[$s->id]));
                    $s->update(['status' => $e instanceof StaleRepository ? 'pending' : 'failed', 'error' => $error, 'report' => ['base' => $base] + $s->report] + $decided);
                }
                Log::warning("Omnibot: {$names} nicht veröffentlicht: {$error}");

                return $error;
            }

            $stamp = now()->format('Ymd-His');
            foreach ($delete as $path) {
                $this->library->read($path) !== null && $this->library->retire($path, $stamp);
                unset($manifest['files'][$path], $manifest['history'][$path]);
            }
            foreach ($write as $path => $data) {
                $old = $this->library->read($path);
                if ($old !== $data) {
                    $old !== null && $this->library->retire($path, $stamp);
                    $this->library->write($path, $data);
                }
                $manifest['files'][$path] = Library::sha($data);
                $manifest['history'][$path] ??= ['origin' => 'upload', 'date' => now()->format('Y-m-d')];
            }
            $manifest['commit'] = $commit;
            $this->library->writeJson('manifest.json', $manifest);
            OmnibotSubmission::whereIn('id', $submissions->pluck('id'))->update(['status' => 'published', 'error' => null, 'commit' => $commit] + $decided);
            $this->nav = null;
            foreach ($submissions->pluck('game')->unique() as $game) {
                $this->library->rebuild($game);
            }
            $push && $this->github->release($submissions->count().' '.strtoupper($submissions->pluck('game')->unique()->implode('/')).' maps', "{$names}\n\nhttps://wolffiles.eu/tools/omni-bot");

            return null;
        });
    }

    /** Wohin die Dateien einer Vorlage gehören. @return array{array<string, string>, list<string>} [Pfad => Inhalt, zu ersetzende Pfade] */
    public function plan(OmnibotSubmission $s): array
    {
        $write = $delete = [];
        $now = $this->navFiles($s->game)[$s->map] ?? [];
        foreach ($s->files as $file) {
            $data = $this->library->read($s->folder().'/'.$file['name']);
            if ($data === null || Library::sha($data) !== $file['sha']) {
                throw new RuntimeException("Inhalt von {$file['name']} fehlt");
            }
            // Immer klein: ET: Legacy fragt unter Linux nur nach kleinen Namen, das Repository nimmt nur solche an
            $name = strtolower($file['name']);
            $role = Library::split($name)[1];
            foreach ($now as $other => $path) {
                if ($other !== $name && Library::split($other)[1] === $role) {
                    $delete[] = $path; // dieselbe Datei in anderer Schreibweise
                }
            }
            $write["{$s->game}/nav/{$name}"] = $data;
        }

        return [$write, array_values(array_diff($delete, array_keys($write)))];
    }

    public function reject(array $ids, ?int $userId = null): int
    {
        return $this->library->exclusive(function () use ($ids, $userId) {
            $submissions = OmnibotSubmission::whereIn('id', $ids)->whereIn('status', [...OmnibotSubmission::OPEN, 'invalid'])->get();
            $published = $this->manifest()['files'];
            $touched = [];
            foreach ($submissions as $s) {
                $shas = array_column($s->files, 'sha', 'name');
                // Lag die Map bisher ungeprüft in der Sammlung, kommt sie dort weg (Sicherung bleibt)
                foreach ($s->kind === 'local' ? $this->library->filesOf($s->game, $s->map) : [] as $name => $path) {
                    $data = (string) $this->library->read($path);
                    $garbage = isset($s->report['errors'][$name]) && ! Library::inspect($name, $data)['ok'];
                    if (! isset($published[$path]) && ($garbage || ($shas[$name] ?? null) === Library::sha($data))) {
                        $this->library->retire($path, now()->format('Ymd-His'));
                        $touched[$s->game] = true;
                    }
                }
                $s->update(['status' => 'rejected', 'decided_by' => $userId, 'decided_at' => now()]);
            }
            $this->nav = null;
            foreach (array_keys($touched) as $game) {
                $this->library->rebuild($game);
            }

            return $submissions->count();
        });
    }

    /** Abgelehntes noch einmal vorlegen. */
    public function reopen(int $id): bool
    {
        $s = OmnibotSubmission::where('status', 'rejected')->find($id);
        $hasWay = collect($s?->files)->contains(fn ($f) => Library::split($f['name'])[1] === 'way');

        return (bool) $s?->update(['status' => $hasWay ? 'pending' : 'invalid', 'decided_by' => null, 'decided_at' => null]);
    }

    // ---- Abgleich mit GitHub ----

    /**
     * Übernimmt neue, geänderte und gelöschte Dateien. Was nur hier liegt, bleibt liegen und wird dem Admin vorgelegt.
     *
     * @return array{added: int, changed: int, deleted: int, waiting: int, commit: string}
     */
    public function sync(): array
    {
        try {
            $result = $this->library->exclusive(fn () => $this->pull(), 300);
            $this->library->writeJson('sync.json', ['at' => now()->toIso8601String(), 'ok' => true] + $result);
        } catch (Throwable $e) {
            $error = GitHub::clean($e->getMessage());
            Log::error("Omnibot: Abgleich fehlgeschlagen: {$error}");
            // Bei voller Platte scheitert auch das; der erste Fehler zählt
            rescue(fn () => $this->library->writeJson('sync.json', ['at' => now()->toIso8601String(), 'ok' => false, 'error' => $error]), report: false);
            throw new RuntimeException($error);
        }
        $this->retryFailed();

        return $result;
    }

    private function pull(): array
    {
        $this->nav = null;
        $remote = $this->github->fetch();
        $manifest = $this->manifest();
        // Ein leeres oder halbes Repository ist eher ein Fehler als Absicht
        if (! $remote['files'] || count($remote['files']) < count($manifest['files']) / 2) {
            throw new RuntimeException(count($remote['files']).' Dateien auf GitHub, vorher '.count($manifest['files']).': Abgleich abgebrochen.');
        }
        $stamp = now()->format('Ymd-His');
        $count = ['added' => 0, 'changed' => 0, 'deleted' => 0];
        $own = $fetch = [];
        foreach ($remote['files'] as $path => $sha) {
            $local = $this->library->read($path);
            $localSha = $local === null ? null : Library::sha($local);
            if ($localSha === $sha) {
                continue;
            }
            if ($local !== null && $localSha !== ($manifest['files'][$path] ?? null)) {
                $own[$path] = $local; // hier geändert, nicht von GitHub
            }
            $count[$local === null ? 'added' : 'changed']++;
            $fetch[$sha][] = $path;
        }
        foreach ($this->github->contents(array_keys($fetch)) as $sha => $data) {
            foreach ($fetch[$sha] as $path) {
                $this->library->read($path) !== null && $this->library->retire($path, $stamp);
                $this->library->write($path, $data);
            }
        }
        foreach (array_diff_key($manifest['files'], $remote['files']) as $path => $sha) {
            if (($local = $this->library->read($path)) !== null) {
                Library::sha($local) === $sha || $own[$path] = $local;
                $this->library->retire($path, $stamp);
                $count['deleted']++;
            }
        }
        $manifest = ['commit' => $remote['commit'], 'synced_at' => now()->toIso8601String(), 'files' => $remote['files'], 'history' => array_intersect_key($this->github->history(), $remote['files'])];
        $this->library->writeJson('manifest.json', $manifest);
        foreach (Library::GAMES as $game) {
            $this->library->rebuild($game);
        }

        return $count + ['waiting' => $this->stageLocal($own, $manifest['files']), 'commit' => $remote['commit']];
    }

    /** Was nur auf dem Server liegt (etwa weil ein Hochladen zu GitHub scheiterte), bekommt der Admin vorgelegt. */
    private function stageLocal(array $own, array $published): int
    {
        $maps = [];
        foreach (Library::GAMES as $game) {
            foreach ($this->library->files($game) as $path) {
                isset($published[$path]) || $maps[$game][Library::split(basename($path))[0]] = [];
            }
        }
        foreach ($own as $path => $data) {
            $maps[strstr($path, '/', true)][Library::split(basename($path))[0]][basename($path)] = $data;
        }
        $this->nav = null;
        $waiting = 0;
        foreach ($maps as $game => $list) {
            foreach ($list as $map => $files) {
                $files += $this->current($game, (string) $map);
                // Kaputte Zweitfassungen in anderer Schreibweise weglassen, sonst zählt die falsche
                if (array_filter(array_keys($files), fn ($n) => str_ends_with(strtolower($n), '.way'))) {
                    $upload = WaypointFiles::forMap((string) $map)->keys()->first();
                    $waiting += in_array($this->stage($game, (string) $map, $files, $upload, true), ['new', 'pending'], true) ? 1 : 0;
                }
            }
        }

        return $waiting;
    }

    /** Freigegebenes, das GitHub nicht annahm, noch einmal versuchen. */
    private function retryFailed(): void
    {
        $published = $this->manifest()['files'];
        $ready = OmnibotSubmission::where('status', 'failed')->orderBy('id')->limit(200)->get()->filter(function (OmnibotSubmission $s) use ($published) {
            try {
                [$write, $delete] = $this->plan($s);
            } catch (Throwable) {
                return false;
            }
            $now = array_intersect_key($published, $write + array_flip($delete));
            ksort($now);
            $base = $s->report['base'] ?? [];
            ksort($base);
            if ($now !== $base) {
                $s->update(['status' => 'pending', 'error' => 'Auf GitHub hat sich diese Map inzwischen geändert, bitte neu entscheiden.']);

                return false;
            }

            return true;
        });
        foreach ($ready->unique(fn ($s) => $s->game.'/'.$s->map)->chunk(self::MAX_APPROVE) as $chunk) {
            if ($this->approve($chunk->pluck('id')->all()) !== null) {
                break; // dieselbe Ursache träfe auch die übrigen
            }
        }
    }

    public function rebuildIndex(string $game = 'et'): array
    {
        return $this->library->rebuild($game);
    }

    /** Zahlen und letzter Abgleich für den Admin-Bereich. */
    public function status(): array
    {
        return $this->library->json('sync.json') + ['at' => null, 'ok' => null, 'error' => null]
            + ['token' => (string) config('services.omnibot.github_token') !== '', 'counts' => $this->counts()];
    }

    private function counts(): Collection
    {
        return OmnibotSubmission::selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n);
    }
}
