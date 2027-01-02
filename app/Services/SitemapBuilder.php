<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Demo;
use App\Models\File;
use App\Models\ForumCategory;
use App\Models\ForumThread;
use App\Models\LuaScript;
use App\Models\Page;
use App\Models\Post;
use App\Models\Tracker\TrackerServer;
use App\Models\Tutorial;
use App\Models\WikiArticle;
use App\Models\WikiCategory;
use App\Support\FileSeo;
use App\Support\Locales;
use App\Support\StructuredData;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File as Disk;
use Illuminate\Support\Facades\Route;
use XMLWriter;

/**
 * Baut die Sitemap in Teilen nach storage/app/sitemap. Ein Datum (lastmod) steht nur, wo die letzte Änderung wirklich
 * bekannt ist. Nicht enthalten: Profile von Spielern und Mitgliedern, Suchergebnisse, Filter und leere Listen.
 *
 * Eintrag: url, lastmod, alternates [Sprache => Adresse], images (Adressen), video
 */
class SitemapBuilder
{
    /** Dateien je Teil, erlaubt sind 50.000 Adressen und 50 MB */
    private const CHUNK = 5000;

    private const NS = [
        'xhtml' => 'http://www.w3.org/1999/xhtml',
        'image' => 'http://www.google.com/schemas/sitemap-image/1.1',
        'video' => 'http://www.google.com/schemas/sitemap-video/1.1',
    ];

    public static function dir(): string
    {
        return storage_path('app/sitemap');
    }

    /** @return array<string, int> Teil => Zahl der Adressen */
    public function build(): array
    {
        $before = app()->getLocale();
        app()->setLocale(Locales::MAIN);
        $dir = self::dir();
        $this->clearLeftovers($dir);
        $new = $dir.'.'.bin2hex(random_bytes(4));
        Disk::ensureDirectoryExists($dir);
        Disk::ensureDirectoryExists($new);

        try {
            $counts = $dates = [];
            foreach ($this->parts() as $name => $entries) {
                [$count, $date] = $this->writePart("{$new}/{$name}.xml", $entries);
                if ($count) {
                    [$counts[$name], $dates[$name]] = [$count, $date];
                }
            }
            $this->writeIndex("{$new}/index.xml", $dates);

            // Erst die Teile, dann das Verzeichnis, zuletzt weg mit Teilen, die es nicht mehr gibt
            foreach ([...array_keys($counts), 'index'] as $name) {
                rename("{$new}/{$name}.xml", "{$dir}/{$name}.xml");
            }
            foreach (glob("{$dir}/*.xml") ?: [] as $file) {
                $name = basename($file, '.xml');
                $name === 'index' || isset($counts[$name]) || unlink($file);
            }

            return $counts;
        } finally {
            Disk::deleteDirectory($new);
            app()->setLocale($before);
        }
    }

    /** Bricht ein Lauf hart ab (Speicher, Zeit, Neustart), bleibt sein Ordner liegen. */
    private function clearLeftovers(string $dir): void
    {
        foreach (glob($dir.'.*', GLOB_ONLYDIR) ?: [] as $old) {
            if (@filemtime($old) < time() - 3600) {
                Disk::deleteDirectory($old);
            }
        }
    }

    /** @return iterable<string, iterable<array>> */
    private function parts(): iterable
    {
        yield 'pages' => $this->pages();
        yield 'categories' => $this->categories();
        // Fester Abstand nach Nummer: Neue Dateien ändern nur den letzten Teil
        $last = (int) File::approved()->max('id');
        for ($from = 1, $n = 1; $from <= $last; $from += self::CHUNK, $n++) {
            yield "files-{$n}" => $this->files($from, $from + self::CHUNK - 1);
        }
        yield 'wiki' => $this->wiki();
        yield 'forum' => $this->forum();
        yield 'demos' => $this->demos();
        yield 'servers' => $this->servers();
    }

    /** Eine Seite in allen Sprachen, in denen es sie gibt, jede mit Verweis auf die anderen. */
    private static function each(string $url, array $locales, mixed $lastmod = null, array $more = []): iterable
    {
        $alternates = SeoService::alternates($url, $locales);
        foreach ($alternates ? array_unique(array_values($alternates)) : [$url] as $loc) {
            yield ['url' => $loc, 'lastmod' => $lastmod, 'alternates' => $alternates] + $more;
        }
    }

    private function pages(): iterable
    {
        $files = self::newestFile();
        $newest = [
            'home' => $files, 'files' => $files, 'categories' => $files,
            'forum' => ForumThread::max('last_post_at'),
            'demos' => Demo::approved()->max('published_at'),
            'news' => Post::published()->max('published_at'),
            'lua' => LuaScript::approved()->max('published_at'),
            'tutorials' => Tutorial::published()->max('published_at'),
        ];
        foreach (SeoService::PAGES as $route => $page) {
            // Leere Listen stehen auf noindex
            if (array_key_exists($page, $newest) && ! $newest[$page] && $page !== 'home') {
                continue;
            }
            yield from self::each(SeoService::absolute(route($route)), Locales::site(), $newest[$page] ?? null);
        }
        foreach ([[], ['game' => 'rtcw']] as $game) {
            yield ['url' => route('tools.omnibot', $game)];
        }
        foreach (['tools.nickname-generator', 'tools.campaign-creator', 'credits', 'api-docs', 'wayback.home', 'achievements.index'] as $route) {
            if (Route::has($route) && ! Route::getRoutes()->getByName($route)->getDomain()) {
                yield ['url' => route($route)];
            }
        }
        foreach (Page::published()->get() as $page) {
            yield from self::each(route('pages.show', $page->slug), SeoService::germanFirst($page->content_translations));
        }
        foreach (Post::published()->orderByDesc('published_at')->get() as $post) {
            yield from self::each(route('posts.show', $post), SeoService::germanFirst($post->content_translations), $post->published_at);
        }
        foreach (LuaScript::approved()->get() as $script) {
            yield ['url' => route('lua.show', $script), 'lastmod' => $script->published_at];
        }
        foreach (Tutorial::published()->get() as $tutorial) {
            yield ['url' => route('tutorials.show', $tutorial->slug), 'lastmod' => $tutorial->published_at];
        }
    }

    private static function newestFile(): ?string
    {
        return max(File::approved()->max('published_at'), File::approved()->max('content_updated_at'), File::approved()->max('created_at'));
    }

    private function categories(): iterable
    {
        // Eine Abfrage über alle Kategorien, dazu zählt jede ihre Unterkategorien mit
        $own = File::approved()->whereNotNull('category_id')->groupBy('category_id')->toBase()
            ->selectRaw('category_id, MAX(COALESCE(published_at, created_at)) as published, MAX(content_updated_at) as changed')->get()->keyBy('category_id');
        $all = Category::where('is_active', true)->get();
        foreach ($all as $category) {
            $dates = $all->where('parent_id', $category->id)->pluck('id')->push($category->id)
                ->flatMap(fn ($id) => isset($own[$id]) ? [$own[$id]->published, $own[$id]->changed] : [])->filter();
            if ($dates->isNotEmpty() && ($category->is_visible ?? true)) {
                yield from self::each(route('categories.show', $category), Locales::site(), $dates->max());
            }
        }
    }

    private function files(int $from, int $to): iterable
    {
        $files = File::approved()->whereBetween('id', [$from, $to])->with(['category', 'screenshots'])
            ->lazyById(500);
        foreach ($files as $file) {
            $url = route('files.show', $file);
            $show = ! $file->has_historical_symbols; // dort keine Vorschaubilder
            yield from self::each($url, FileSeo::locales($file), $file->contentDate(), [
                'images' => $show ? $file->screenshots->pluck('url')->take(20)->all() : [],
                'video' => $show ? self::video($file) : null,
            ]);
        }
    }

    /** Pflichtangaben von Google: Vorschaubild, Titel, Beschreibung und Adresse des Players. */
    private static function video(File $file): ?array
    {
        $id = File::youtubeIdFrom($file->youtube_id);
        $text = $id ? FileSeo::description($file) : '';
        if (! $id || $text === '') {
            return null;
        }

        return array_filter([
            'thumbnail_loc' => StructuredData::youtubeImage($id),
            'title' => __('seo.video_title', ['name' => $file->title]),
            'description' => $text,
            'player_loc' => StructuredData::youtubePlayer($id),
            'publication_date' => $file->youtube_published_at?->toW3cString(),
        ]);
    }

    /** Jede Sprache eines Wiki-Artikels als eigene Adresse, mit Verweis auf die anderen. */
    private function wiki(): iterable
    {
        $articles = WikiArticle::published()->main()->where('is_redirect', false)->forList()->get();
        $newest = $articles->flatMap(fn ($a) => $a->translations->pluck('updated_at'))->filter()->max();
        yield ['url' => route('wiki.special.categories'), 'lastmod' => $newest];

        foreach (WikiCategory::withCounts()->where('article_count', '>', 0) as $category) {
            yield ['url' => route('wiki.index', ['category' => $category->slug])];
        }
        foreach ($articles as $a) {
            $texts = $a->translations->keyBy('locale');
            if ($texts->count() < 2) {
                yield ['url' => route('wiki.show', $a->slug), 'lastmod' => $texts->first()->updated_at ?? $a->updated_at];

                continue;
            }
            // Dieselbe Regel wie im Kopf der Seite (WikiController::seo)
            $links = SeoService::alternates(route('wiki.show', $a->slug), $texts->keys()->all(), $a->textFor(Locales::MAIN)->locale);
            foreach ($texts as $l => $t) {
                yield ['url' => $links[$l], 'lastmod' => $t->updated_at, 'alternates' => $links];
            }
        }
    }

    private function forum(): iterable
    {
        $newest = ForumThread::groupBy('forum_category_id')->toBase()->selectRaw('forum_category_id, MAX(last_post_at) as at')->pluck('at', 'forum_category_id');
        foreach (ForumCategory::all() as $category) {
            if ($newest->has($category->id)) {
                yield ['url' => route('forum.category', $category), 'lastmod' => $newest[$category->id]];
            }
        }
        foreach (ForumThread::with('category')->lazyById(500) as $thread) {
            if ($thread->category && $thread->posts_count > 0) {
                yield ['url' => route('forum.thread', [$thread->category, $thread]), 'lastmod' => $thread->last_post_at ?? $thread->created_at];
            }
        }
    }

    private function demos(): iterable
    {
        foreach (Demo::approved()->lazyById(500) as $demo) {
            yield ['url' => route('demos.show', $demo), 'lastmod' => $demo->published_at ?? $demo->created_at];
        }
    }

    /** Server, die es gibt und auf denen gespielt wird. Ohne Datum: Die Zahlen dort ändern sich ständig. */
    private function servers(): iterable
    {
        $servers = TrackerServer::active()->where('is_private', false)->where('needs_password', false)->where('last_seen_at', '>=', now()->subDays(7))
            // Nicht tracker_servers.total_unique_players: Die Spalte füllt niemand
            ->whereIn('id', DB::table('tracker_server_rankings')->where('unique_players_30d', '>=', 5)->select('server_id'))
            ->whereNotNull('hostname_clean')->where('hostname_clean', '!=', '')->orderBy('id')->pluck('id');
        foreach ($servers as $id) {
            yield ['url' => route('tracker.server.show', $id)];
        }
    }

    /** @return array{int, ?Carbon} Zahl der Adressen und jüngstes Datum */
    private function writePart(string $file, iterable $entries): array
    {
        $xml = $this->open($file, 'urlset');
        foreach (self::NS as $prefix => $uri) {
            $xml->writeAttribute("xmlns:{$prefix}", $uri);
        }
        $count = 0;
        $newest = null;
        foreach ($entries as $entry) {
            $date = self::date($entry['lastmod'] ?? null);
            $newest = max($newest, $date);
            $xml->startElement('url');
            self::text($xml, 'loc', SeoService::absolute($entry['url']));
            $date && $xml->writeElement('lastmod', $date->toW3cString());
            foreach ($entry['alternates'] ?? [] as $locale => $url) {
                $xml->startElement('xhtml:link');
                $xml->writeAttribute('rel', 'alternate');
                $xml->writeAttribute('hreflang', $locale);
                $xml->writeAttribute('href', SeoService::absolute($url));
                $xml->endElement();
            }
            foreach ($entry['images'] ?? [] as $image) {
                $xml->startElement('image:image');
                self::text($xml, 'image:loc', $image);
                $xml->endElement();
            }
            if ($entry['video'] ?? null) {
                $xml->startElement('video:video');
                foreach ($entry['video'] as $key => $value) {
                    self::text($xml, "video:{$key}", $value);
                }
                $xml->endElement();
            }
            $xml->endElement();
            ++$count % 500 === 0 && $xml->flush();
        }
        $this->close($xml);

        return [$count, $newest];
    }

    /** @param array<string, ?Carbon> $dates */
    private function writeIndex(string $file, array $dates): void
    {
        $xml = $this->open($file, 'sitemapindex');
        foreach ($dates as $name => $date) {
            $xml->startElement('sitemap');
            self::text($xml, 'loc', SeoService::absolute(route('sitemap.part', $name)));
            $date && $xml->writeElement('lastmod', $date->toW3cString());
            $xml->endElement();
        }
        $this->close($xml);
    }

    private function open(string $file, string $root): XMLWriter
    {
        $xml = new XMLWriter;
        if (! $xml->openUri($file)) {
            throw new \RuntimeException("Kann {$file} nicht schreiben.");
        }
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement($root);
        $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');

        return $xml;
    }

    private function close(XMLWriter $xml): void
    {
        $xml->endElement();
        $xml->endDocument();
        $xml->flush();
    }

    /** Steuerzeichen aus alten Titeln sind in XML nicht erlaubt */
    private static function text(XMLWriter $xml, string $name, string $value): void
    {
        $xml->writeElement($name, (string) preg_replace('/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub($value)));
    }

    private static function date(mixed $value): ?Carbon
    {
        $date = $value ? Carbon::parse($value) : null;

        return $date?->isFuture() ? null : $date;
    }
}
