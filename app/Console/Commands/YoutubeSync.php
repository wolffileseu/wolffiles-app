<?php

namespace App\Console\Commands;

use App\Models\File;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * Trägt die Videos des YouTube-Kanals bei den passenden Maps ein (YouTube Data API v3).
 * Füllt nur leere Felder. Zuordnung: Link zur Datei in der Videobeschreibung, sonst genau gleicher Name.
 */
class YoutubeSync extends Command
{
    protected $signature = 'youtube:sync
        {--all : Alle Videos prüfen (sonst einmal am Tag alle, dazwischen nur die neuesten 50)}
        {--dry-run : Nur anzeigen, nichts ändern}';

    protected $description = 'Map-Videos des YouTube-Kanals bei den Dateien eintragen';

    private const API = 'https://www.googleapis.com/youtube/v3/playlistItems';

    private const FULL_PASS = 'youtube-sync:full';

    /** Name => [Familie => true] */
    private ?array $names = null;

    public function handle(): int
    {
        $key = (string) config('services.youtube.key');
        if ($key === '') {
            $this->info('YOUTUBE_API_KEY fehlt, Abgleich ist aus.');

            return self::SUCCESS;
        }
        $channel = (string) config('services.youtube.channel');
        if (! preg_match('/^UC[\w-]{22}$/D', $channel)) {
            $this->error('YOUTUBE_CHANNEL_ID ist keine Kanal-Kennung (UC…).');

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $all = $this->option('all') || Cache::get(self::FULL_PASS) !== today()->toDateString();
        $videos = $this->videos($key, 'UU'.substr($channel, 2), $all);
        if ($videos === null) {
            return self::FAILURE;
        }

        $used = DB::table('files')->whereIn('youtube_id', array_keys($videos))->pluck('youtube_id')->flip();
        $n = ['eingetragen' => 0, 'schon eingetragen' => 0, 'Datei hat schon ein Video' => 0, 'ohne Treffer' => 0];
        $filled = [];
        foreach ($videos as $id => $video) {
            if ($used->has($id)) {
                $n['schon eingetragen']++;

                continue;
            }
            $name = OutputFormatter::escape(preg_replace('/[\x00-\x1f\x7f]+/', ' ', $video['title']));
            $file = $this->byLink($video['description']) ?? $this->byName($video['title']);
            if (! $file) {
                $n['ohne Treffer']++;
                $this->line("Ohne Treffer: {$name} ({$id})");
            } elseif (filled($file->youtube_id) || isset($filled[$file->id])) {
                $n['Datei hat schon ein Video']++;
                $this->line("Datei {$file->id} hat schon ein Video: {$name} ({$id})");
            } else {
                // Ohne Model-Ereignisse; die Bedingung schützt ein inzwischen von Hand eingetragenes Video.
                $ok = $dry || DB::table('files')->where('id', $file->id)
                    ->where(fn ($q) => $q->whereNull('youtube_id')->orWhere('youtube_id', ''))->update(['youtube_id' => $id, 'content_updated_at' => now()]);
                $n[$ok ? 'eingetragen' : 'Datei hat schon ein Video']++;
                $filled[$file->id] = true;
                $this->line("Datei {$file->id} <- {$name} ({$id})");
            }
        }

        $dry || $this->saveDates($videos);

        if ($all && ! $dry) {
            Cache::put(self::FULL_PASS, today()->toDateString(), now()->addDays(2));
        }
        $this->info(($dry ? 'Probelauf: ' : 'Geprüft: ').count($videos).' öffentliche Videos'.($all ? '' : ' (nur die neuesten)'));
        foreach ($n as $what => $count) {
            $this->line("  {$what}: {$count}");
        }

        return self::SUCCESS;
    }

    /** Erscheinungsdatum der Videos nachtragen, wo es noch fehlt (für Suchmaschinen). */
    private function saveDates(array $videos): void
    {
        $missing = DB::table('files')->whereIn('youtube_id', array_keys($videos))->whereNull('youtube_published_at')->distinct()->pluck('youtube_id');
        foreach ($missing as $id) {
            $time = strtotime($videos[$id]['published'] ?? '');
            if ($time) {
                DB::table('files')->where('youtube_id', $id)->update(['youtube_published_at' => date('Y-m-d H:i:s', $time)]);
            }
        }
    }

    /** Öffentliche Videos [id => title, description, published], neueste zuerst; null bei einem Fehler. */
    private function videos(string $key, string $playlist, bool $all): ?array
    {
        $videos = $seen = [];
        $page = null;
        do {
            try {
                // Schlüssel nur als Kopfzeile: in Adressen landet er in Logs und Fehlermeldungen.
                $response = Http::withHeaders(['X-goog-api-key' => $key])->acceptJson()->timeout(20)->get(self::API, array_filter([
                    'part' => 'snippet,contentDetails,status', 'playlistId' => $playlist, 'maxResults' => 50, 'pageToken' => $page,
                ]));
            } catch (\Throwable $e) {
                $this->error('YouTube nicht erreichbar ('.class_basename($e).').');

                return null;
            }
            if (! $response->successful() || ! is_array($response->json('items'))) {
                $reason = $response->json('error.errors.0.reason');
                $this->error('YouTube antwortet mit '.$response->status().(is_string($reason) && preg_match('/^\w{1,60}$/D', $reason) ? " ({$reason})" : '').'.');

                return null;
            }
            foreach ($response->json('items') as $item) {
                $id = $item['contentDetails']['videoId'] ?? '';
                if (($item['status']['privacyStatus'] ?? '') === 'public' && is_string($id) && preg_match('/^[\w-]{11}$/D', $id)) {
                    $videos[$id] ??= ['title' => (string) ($item['snippet']['title'] ?? ''), 'description' => (string) ($item['snippet']['description'] ?? ''),
                        'published' => (string) ($item['contentDetails']['videoPublishedAt'] ?? '')];
                }
            }
            $page = $response->json('nextPageToken');
            $again = $all && is_string($page) && $page !== '' && ! isset($seen[$page]);
            $seen[(string) $page] = true;
        } while ($again);

        return $videos;
    }

    /** Die verlinkte Datei; mehrere verschiedene Maps in einer Beschreibung sagen nichts aus. */
    private function byLink(string $description): ?File
    {
        if (! preg_match_all('~(?<![\w.-])(?:www\.)?wolffiles\.eu/files/([a-z0-9_-]+)~i', $description, $m)) {
            return null;
        }
        $files = File::approved()->whereIn('slug', array_unique($m[1]))->with('category:id,slug')->get(['id', 'family_id', 'youtube_id', 'category_id']);
        // Neben der Map sind oft ihre Bot-Dateien verlinkt: dann zählt nur die Map.
        $maps = $files->filter(fn (File $f) => in_array($f->category?->slug, File::MAP_CATEGORIES, true))->values();
        $files = $maps->isNotEmpty() ? $maps : $files;

        return match (true) {
            $files->count() === 1 => $files->first(),
            $files->unique(fn (File $f) => $f->family_id ?? $f->id)->count() === 1 => $this->head($files->first()->family_id),
            default => null,
        };
    }

    /** Genau gleicher Name, und nur wenn er zu einer einzigen Datei oder Familie gehört; dann deren neueste Version. */
    private function byName(string $title): ?File
    {
        $families = $this->names()[self::normalise(self::mapPart($title))] ?? [];

        return count($families) === 1 ? $this->head(array_key_first($families)) : null;
    }

    private function head(int $family): ?File
    {
        return File::familyHeads()->where(fn ($q) => $q->where('files.id', $family)->orWhere('files.family_id', $family))
            ->first(['id', 'family_id', 'youtube_id']);
    }

    private function names(): array
    {
        if ($this->names !== null) {
            return $this->names;
        }
        $this->names = [];
        File::approved()->whereHas('category', fn ($q) => $q->whereIn('slug', File::MAP_CATEGORIES))
            ->select(['id', 'family_id', 'title', 'version', 'map_name'])
            ->chunkById(1000, function (Collection $files) {
                foreach ($files as $file) {
                    foreach ([$file->title, $file->title.' '.$file->version, $file->map_name] as $name) {
                        $name = self::normalise((string) $name);
                        if ($name !== '') {
                            $this->names[$name][$file->family_id ?? $file->id] = true;
                        }
                    }
                }
            });

        return $this->names;
    }

    /** "Falkenstein 1.0.11 – Wolfenstein: Enemy Territory" → "Falkenstein 1.0.11" */
    public static function mapPart(string $title): string
    {
        return trim(preg_replace('~\s+[–—-]\s*(?:Wolfenstein|Return to Castle)\b.*$~isu', '', $title) ?? $title);
    }

    /** Groß/klein, Satzzeichen, Unterstriche und ein "v" vor der Versionsnummer zählen nicht. */
    public static function normalise(string $name): string
    {
        $name = preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($name)) ?? '';

        return trim(preg_replace('/\bv ?(?=\d)/u', '', $name));
    }
}
