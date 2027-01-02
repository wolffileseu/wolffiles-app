<?php

namespace App\Console\Commands;

use App\Models\File;
use App\Models\Post;
use App\Models\WikiArticle;
use App\Services\SeoService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Meldet neue und geänderte Seiten an IndexNow (Bing, Yandex u. a.). Läuft nur von Hand und nur mit INDEXNOW_KEY.
 * Gesendet werden nur Adressen, die auch in der Sitemap stehen.
 */
class SeoIndexNow extends Command
{
    protected $signature = 'seo:indexnow {--hours=24 : Änderungen der letzten Stunden} {--dry-run : Nur anzeigen, nichts senden}';

    protected $description = 'Geänderte Seiten an IndexNow melden (nur mit INDEXNOW_KEY)';

    private const API = 'https://api.indexnow.org/indexnow';

    public static function key(): ?string
    {
        $key = config('seo.indexnow_key');

        return is_string($key) && preg_match('/^[a-zA-Z0-9-]{8,128}$/D', $key) ? $key : null;
    }

    public function handle(): int
    {
        $key = self::key();
        if ($key === null && ! $this->option('dry-run')) {
            $this->info('INDEXNOW_KEY fehlt oder ist ungültig, es wird nichts gesendet.');

            return self::SUCCESS;
        }
        $urls = $this->urls(max(1, (int) $this->option('hours')));
        if ($this->option('dry-run') || ! $urls) {
            array_map(fn ($url) => $this->line($url), $urls);
            $this->info(count($urls).' Adressen, nichts gesendet.');

            return self::SUCCESS;
        }

        try {
            $response = Http::timeout(20)->asJson()->post(self::API, [
                'host' => parse_url((string) config('app.url'), PHP_URL_HOST),
                'key' => $key,
                'keyLocation' => SeoService::absolute(route('indexnow.key')),
                'urlList' => $urls,
            ]);
        } catch (\Throwable $e) {
            $this->error('IndexNow nicht erreichbar ('.class_basename($e).').');

            return self::FAILURE;
        }
        if (! $response->successful()) {
            $this->error('IndexNow antwortet mit '.$response->status().'.');

            return self::FAILURE;
        }
        $this->info(count($urls).' Adressen gemeldet.');

        return self::SUCCESS;
    }

    /** @return list<string> höchstens 10.000, mehr nimmt IndexNow nicht an */
    private function urls(int $hours): array
    {
        $since = now()->subHours($hours);
        $files = File::approved()->where(fn ($q) => $q->where('published_at', '>=', $since)->orWhere('content_updated_at', '>=', $since))
            ->limit(9000)->pluck('slug')->map(fn ($slug) => route('files.show', $slug));
        $posts = Post::published()->where('published_at', '>=', $since)->pluck('slug')->map(fn ($slug) => route('posts.show', $slug));
        $wiki = WikiArticle::published()->main()->where('is_redirect', false)
            ->whereHas('translations', fn ($q) => $q->where('updated_at', '>=', $since))->pluck('slug')->map(fn ($slug) => route('wiki.show', $slug));

        return $files->concat($posts)->concat($wiki)->map(SeoService::absolute(...))->unique()->take(10000)->values()->all();
    }
}
