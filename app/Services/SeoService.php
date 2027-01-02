<?php

namespace App\Services;

use App\Helpers\BBCode;
use App\Helpers\CountryList;
use App\Models\Category;
use App\Models\Demo;
use App\Models\File;
use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\LuaScript;
use App\Models\Page;
use App\Models\Post;
use App\Models\Clan;
use App\Models\Tracker\TrackerClan;
use App\Models\Tracker\TrackerPlayer;
use App\Models\Tracker\TrackerServer;
use App\Models\Tutorial;
use App\Support\FileSeo;
use App\Support\Locales;
use App\Support\StructuredData;
use Illuminate\Support\Str;

/**
 * Die eine Stelle für alles, was Suchmaschinen im Kopf einer Seite lesen: Titel, Beschreibung, canonical, hreflang, robots
 * und Open Graph. Jede Seite gibt höchstens ihre Angaben mit (for…()), resolve() macht daraus die fertigen Werte.
 *
 * Angaben: title, description, canonical, paged (?page= gehört zur Adresse), locales (Sprachen mit eigener Fassung),
 * main (Sprache der Adresse ohne ?lang=, sonst Englisch), robots, empty (Liste ohne Treffer), image, og:type, breadcrumbs, schema.
 */
class SeoService
{
    private const BRAND = 'Wolffiles.eu';

    /** Übersichten mit eigenem Titel und Text (seo.<Name>_title, seo.<Name>_text), in allen Sprachen der Website. */
    public const PAGES = [
        'home' => 'home', 'files.index' => 'files', 'categories.index' => 'categories', 'forum.index' => 'forum',
        'tracker.index' => 'tracker', 'tracker.servers' => 'servers', 'tracker.players' => 'players', 'tracker.rankings' => 'rankings',
        'tracker.clans' => 'clans', 'tracker.matches.browse' => 'matches', 'tracker.weapons.index' => 'weapons', 'tracker.map' => 'worldmap',
        'demos.index' => 'demos', 'statistics' => 'statistics', 'posts.index' => 'news', 'lua.index' => 'lua', 'tutorials.index' => 'tutorials',
    ];

    /** Kleinere Seiten mit eigenem Titel => Text für die Beschreibung */
    private const TEXTS = [
        'achievements.index' => 'badges.subtitle', 'wayback.home' => 'wayback.meta', 'testserver.index' => 'testserver.intro_text',
        'tracker.rankings.players' => 'seo.rankings_players_text', 'tracker.rankings.servers' => 'seo.rankings_servers_text',
        'tracker.scrims' => 'seo.scrims_text', 'clans.recruiting' => 'seo.recruiting_text', 'contact' => 'seo.contact_text', 'donate' => 'seo.donate_text',
    ];

    /** Listen mit Filtern in der Adresse => Parameter, die keine Filter sind, sondern die Seite bestimmen. */
    private const LISTS = [
        'files.index' => [], 'categories.show' => [], 'tracker.servers' => [], 'tracker.players' => [], 'tracker.rankings' => [],
        'tracker.rankings.players' => [], 'tracker.rankings.servers' => [], 'tracker.clans' => [], 'tracker.matches.browse' => [],
        'tracker.weapons.index' => [], 'tracker.weapons.show' => [], 'tracker.scrims' => [], 'demos.index' => [], 'posts.index' => [],
        'lua.index' => [], 'tutorials.index' => [], 'tools.omnibot' => ['game'], 'wiki.index' => ['category'], 'wiki.special.all' => [], 'clans.recruiting' => [],
    ];

    /** Davon ohne Blättern: ?page= ändert dort nichts und zählt nicht als eigene Seite */
    private const ONE_PAGE = ['tracker.rankings', 'tracker.weapons.index', 'tracker.weapons.show', 'tools.omnibot', 'wiki.index'];

    /** Ändern nichts am Inhalt oder nur die Reihenfolge: canonical ohne sie genügt. */
    private const IGNORED = ['page', 'lang', 'locale', 'sort', 'ref', 'fbclid', 'gclid', 'msclkid'];

    /** Seiten ohne Wert für Suchende; was eine Anmeldung braucht, kommt von selbst dazu. */
    private const NOINDEX = [
        'search', 'login', 'register', 'password.*', 'verification.*', 'wiki.history', 'wiki.diff', 'wiki.talk', 'wiki.special.recent',
        'wiki.special.whatlinkshere', 'demos.viewer', 'tracker.compare', 'tracker.player.servers', 'archive.*', 'nda.*', 'testserver.show', 'testserver.launch',
    ];

    private const OG_LOCALES = ['en' => 'en_US', 'de' => 'de_DE', 'fr' => 'fr_FR', 'nl' => 'nl_NL', 'pl' => 'pl_PL', 'cs' => 'cs_CZ', 'fi' => 'fi_FI', 'tr' => 'tr_TR'];

    /** Fertige Werte für components/seo-meta. $title ist der Titel, den die Seite selbst nennt. */
    public static function resolve(array $seo, ?string $title = null): array
    {
        $request = request();
        $route = (string) $request->route()?->getName();
        $error = (bool) ($seo['error'] ?? false);
        $page = $error ? null : (self::PAGES[$route] ?? null);
        $robots = $seo['robots'] ?? (self::isNoindex($route, $seo) ? 'noindex,follow' : null);

        $number = $request->query('page');
        $number = is_string($number) && ctype_digit($number) && strlen($number) < 7 ? (int) $number : 1;
        $paged = $number > 1 && ($seo['paged'] ?? (isset(self::LISTS[$route]) && ! in_array($route, self::ONE_PAGE, true)));

        $name = $seo['title'] ?? ($page ? __("seo.{$page}_title") : $title) ?? '';
        $name = trim((string) preg_replace('/\s+[-–—|]\s+Wolffiles(\.eu)?$/u', '', $name));
        $text = $seo['description'] ?? ($page ? __("seo.{$page}_text") : (! $error && isset(self::TEXTS[$route]) ? __(self::TEXTS[$route]) : null));
        if ($paged) {
            $name .= ' – '.__('seo.page', ['n' => $number]);
            $text = $text ? $text.' '.__('seo.page', ['n' => $number]).'.' : null;
        }

        $locales = $seo['locales'] ?? ($page ? Locales::site() : []);
        $canonical = $seo['canonical'] ?? null;
        // Eigene Hosts (bug.…, dl.…) behalten ihre Adresse, alles andere zählt unter der Hauptadresse
        $canonical = $canonical === null && $request->route()?->getDomain() ? $request->url() : self::absolute($canonical ?? $request->path());
        $base = $canonical;
        $alternates = [];
        if ($paged) {
            // Blätterseiten stehen für sich, aber nur in der Hauptsprache
            $canonical = self::with($canonical, ['page' => $number]);
        } elseif (count($locales) > 1) {
            $alternates = self::alternates($canonical, $locales, $seo['main'] ?? Locales::MAIN);
            $canonical = $alternates[Locales::fromUrl()] ?? $canonical;
        }

        return [
            'title' => self::brand($name),
            'description' => filled($text) ? $text : null,
            // Neben noindex kein canonical: „nicht aufnehmen“ und „dasselbe wie jene Seite“ widersprechen sich
            'canonical' => $robots ? null : $canonical,
            'url' => $error ? null : $canonical,
            'alternates' => $error || $robots ? [] : $alternates,
            'robots' => $robots,
            'og:title' => $name !== '' ? $name : self::BRAND,
            'og:type' => $seo['og:type'] ?? 'website',
            'og:locale' => self::OG_LOCALES[app()->getLocale()] ?? 'en_US',
            'image' => $seo['image'] ?? null,
            'image:alt' => isset($seo['image']) ? ($seo['image:alt'] ?? $name) : null,
            'schema' => array_values(array_filter([
                ...($route === 'home' && ! $error ? [StructuredData::website()] : []),
                ...array_map(fn ($schema) => $paged ? $schema : self::moved($schema, $base, $canonical), $seo['schema'] ?? []),
                StructuredData::breadcrumbs($seo['breadcrumbs'] ?? []),
            ])),
            'verification' => $route === 'home' ? array_filter([
                'google-site-verification' => config('seo.google_verification'),
                'msvalidate.01' => config('seo.bing_verification'),
            ]) : [],
        ];
    }

    /** Strukturierte Daten nennen dieselbe Adresse wie canonical, auch bei ?lang= */
    private static function moved(?array $schema, string $from, string $to): ?array
    {
        foreach (['url', 'mainEntityOfPage'] as $key) {
            if (($schema[$key] ?? null) === $from) {
                $schema[$key] = $to;
            }
        }

        return $schema;
    }

    /** Adressen einer Seite in allen Sprachen, in denen es sie wirklich gibt: [Sprache => Adresse] samt x-default. */
    public static function alternates(string $url, array $locales, string $main = Locales::MAIN): array
    {
        if (count($locales) < 2) {
            return [];
        }
        $out = [];
        foreach ($locales as $locale) {
            $out[$locale] = $locale === $main ? $url : self::with($url, ['lang' => $locale]);
        }

        return $out + ['x-default' => $url];
    }

    private static function isNoindex(string $route, array $seo): bool
    {
        if (($seo['error'] ?? false) || ($seo['empty'] ?? false) || Str::is(self::NOINDEX, $route)) {
            return true;
        }
        $middleware = request()->route()?->gatherMiddleware() ?? [];
        if (in_array('auth', array_filter($middleware, is_string(...)), true)) {
            return true;
        }
        if (! isset(self::LISTS[$route])) {
            return false;
        }
        $filters = array_filter(request()->query(), fn ($value, $key) => filled($value) && ! str_starts_with((string) $key, 'utm_')
            && ! in_array($key, [...self::IGNORED, ...self::LISTS[$route]], true), ARRAY_FILTER_USE_BOTH);

        return $filters !== [];
    }

    /** Immer die Hauptadresse, auch wenn die Seite über einen anderen Host der App geöffnet wurde. */
    public static function absolute(string $url): string
    {
        $base = rtrim((string) config('app.url'), '/');
        $path = preg_replace('~^https?://[^/?#]+~i', '', $url);

        return $base.'/'.ltrim((string) $path, '/');
    }

    private static function with(string $url, array $query): string
    {
        return $url.(str_contains($url, '?') ? '&' : '?').http_build_query($query);
    }

    /** Name der Website dahinter, solange der Titel dann noch in die Trefferliste passt. */
    private static function brand(string $name): string
    {
        return match (true) {
            $name === '' => self::BRAND,
            str_contains($name, 'Wolffiles'), mb_strlen($name) > 45 => $name,
            default => $name.' – '.self::BRAND,
        };
    }

    /** Fließtext ohne HTML und Markdown, auf Länge gebracht; null ohne Inhalt. */
    public static function excerpt(?string $text, int $length = 155): ?string
    {
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', (string) $text)), ENT_QUOTES, 'UTF-8');
        $text = preg_replace(['/^#{1,6}\s+/m', '/\*\*|__|`+/', '/!?\[([^\]]*)\]\([^)]*\)/', '/\s+/u'], ['', '', '$1', ' '], $text);
        $text = trim((string) $text);

        return $text === '' ? null : Str::limit($text, $length, '…', true);
    }

    // ------------------------------------------------------------ Einzelne Seiten

    public static function forFile(File $file): array
    {
        $crumbs = [[__('messages.home'), route('home')], [__('messages.files'), route('files.index')]];
        foreach (array_filter([$file->category?->parent, $file->category]) as $category) {
            $crumbs[] = [$category->getTranslatedName(), route('categories.show', $category)];
        }
        $crumbs[] = [$file->display_title, route('files.show', $file)];
        $description = FileSeo::description($file);

        return [
            'title' => FileSeo::title($file),
            'description' => $description,
            'canonical' => route('files.show', $file),
            'locales' => FileSeo::locales($file),
            // Dateien mit zeitgeschichtlichen Symbolen: kein Vorschaubild in Google/Social Media
            'image' => $file->has_historical_symbols ? null : $file->primary_image_url,
            'image:alt' => $file->display_title,
            'og:type' => 'article',
            'breadcrumbs' => $crumbs,
            'schema' => StructuredData::file($file, $description),
        ];
    }

    public static function forCategory(Category $category, int $count, bool $empty): array
    {
        $root = $category->parent ?? $category;
        $name = $category->getTranslatedName();
        $game = FileSeo::game($root->slug === 'et-quake-wars' ? 'etqw' : ($root->slug === 'rtcw' ? 'rtcw' : $root->name));
        // Filme: die Unterkategorien heißen schon wie das Spiel
        $own = $category->parent && $root->slug !== 'movies';
        $values = ['name' => $name, 'game' => $own ? $game : ($category->parent ? $root->getTranslatedName().': '.$name : ($root->slug === 'movies' ? $name : $game)), 'count' => $count];

        $crumbs = [[__('messages.home'), route('home')], [__('messages.categories'), route('categories.index')]];
        foreach (array_filter([$category->parent, $category]) as $c) {
            $crumbs[] = [$c->getTranslatedName(), route('categories.show', $c)];
        }

        return [
            'title' => __($own ? 'seo.category_title' : 'seo.category_root', $values),
            'description' => trans_choice($own ? 'seo.category_text' : 'seo.category_root_text', $count, $values),
            'canonical' => route('categories.show', $category),
            'paged' => true,
            'locales' => Locales::site(),
            'empty' => $empty,
            // Ausgeblendete Kategorien fehlen auch in Übersicht und Sitemap
            'robots' => $category->is_active && $category->is_visible ? null : 'noindex,follow',
            'breadcrumbs' => $crumbs,
        ];
    }

    public static function forPost(Post $post): array
    {
        $description = self::excerpt($post->translated_content) ?? self::excerpt($post->excerpt);

        return [
            'locales' => self::germanFirst($post->content_translations),
            // Noch nicht erschienen: wie in Liste und Sitemap
            'robots' => $post->published_at?->isPast() ? null : 'noindex,follow',
            'title' => $post->translated_title,
            'description' => $description,
            'canonical' => route('posts.show', $post),
            'og:type' => 'article',
            'breadcrumbs' => [[__('messages.home'), route('home')], [__('site.news'), route('posts.index')], [$post->translated_title, route('posts.show', $post)]],
            'schema' => [StructuredData::article('NewsArticle', $post->translated_title, $description, route('posts.show', $post), $post->published_at ?? $post->created_at, null, $post->user?->display_name)],
        ];
    }

    public static function forPage(Page $page, string $title, ?string $text): array
    {
        return [
            'title' => $title,
            'description' => self::excerpt($text),
            'canonical' => route('pages.show', $page->slug),
            'locales' => self::germanFirst($page->content_translations),
        ];
    }

    /**
     * News und Seiten stehen auf Deutsch in der Datenbank, die übrigen Sprachen als Übersetzung daneben.
     * Ohne englische Fassung zeigt schon die Hauptadresse den deutschen Text, dann gibt es nur diese eine.
     */
    public static function germanFirst(mixed $translations): array
    {
        $texts = array_keys(array_filter(is_array($translations) ? $translations : [], fn ($text) => is_string($text) && trim(strip_tags($text)) !== ''));

        return in_array(Locales::MAIN, $texts, true) ? array_values(array_intersect(Locales::site(), ['de', ...$texts])) : [];
    }

    public static function forForumCategory(ForumCategory $category, bool $empty): array
    {
        $name = $category->translated_name;

        return [
            'title' => __('seo.forum_category_title', ['name' => $name]),
            'description' => self::excerpt($category->translated_description) ?? __('seo.forum_category_text', ['name' => $name]),
            'canonical' => route('forum.category', $category),
            'paged' => true,
            'empty' => $empty,
            'breadcrumbs' => self::forumCrumbs($category),
        ];
    }

    /** @param iterable<ForumPost> $posts Beiträge dieser Seite */
    public static function forThread(ForumThread $thread, iterable $posts, bool $empty): array
    {
        // Ein Thema antwortet unter jeder Kategorie, die Adresse mit der richtigen zählt
        $category = $thread->category;
        $url = route('forum.thread', [$category, $thread]);
        $first = collect($posts)->first();

        return [
            'title' => __('seo.thread_title', ['title' => $thread->title]),
            'description' => ($first ? self::excerpt(self::forumText($first)) : null) ?? __('seo.thread_text', ['title' => $thread->title, 'category' => $category->translated_name]),
            'canonical' => $url,
            'paged' => true,
            'empty' => $empty,
            'og:type' => 'article',
            'breadcrumbs' => [...self::forumCrumbs($category), [$thread->title, $url]],
            'schema' => [StructuredData::thread($thread, $url, $posts)],
        ];
    }

    /** Text eines Beitrags ohne BBCode und ohne Zitate anderer. */
    public static function forumText(ForumPost $post): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', BBCode::parse(self::withoutQuotes($post)))), ENT_QUOTES, 'UTF-8')) ?? '');
    }

    /** Erstes Bild, das der Verfasser selbst gezeigt hat. */
    public static function forumImage(ForumPost $post): ?string
    {
        return preg_match('/\[img(?: width=\d+)?\](https?:\/\/[^\[\s"<>]+)\[\/img\]/i', self::withoutQuotes($post), $m) ? $m[1] : null;
    }

    private static function withoutQuotes(ForumPost $post): string
    {
        return preg_replace('/\[quote(=[^\]]*)?\].*?\[\/quote\]/is', ' ', $post->body) ?? $post->body;
    }

    private static function forumCrumbs(ForumCategory $category): array
    {
        $crumbs = [[__('messages.home'), route('home')], [__('messages.forum_title'), route('forum.index')]];
        foreach (array_filter([$category->parent, $category]) as $c) {
            $crumbs[] = [$c->translated_name, route('forum.category', $c)];
        }

        return $crumbs;
    }

    public static function forServer(TrackerServer $server): array
    {
        $name = trim((string) $server->hostname_clean) ?: (string) $server->full_address;
        $key = str_starts_with((string) $server->game?->short_name, 'RtCW') ? 'rtcw' : 'et'; // „ET 2.60b“, „ETL“, „RtCW Coop“
        $game = FileSeo::game($key);
        $details = implode(', ', array_filter([
            $server->mod_name ? __('seo.d_mod', ['mod' => $server->mod_name]) : null,
            $server->country_code ? CountryList::display($server->country_code, $server->country) : null,
            $server->max_players ? __('seo.d_slots', ['count' => $server->max_players]) : null,
            "{$server->ip}:{$server->port}",
        ]));

        return [
            'title' => __('seo.server_title', ['name' => $name, 'game' => FileSeo::game($key, mb_strlen($name) > 30)]),
            'description' => __('seo.server_text', ['name' => $name, 'game' => $game, 'details' => $details]),
            // Nummer und Kurzname führen zur selben Seite, die Nummer ändert sich nie
            'canonical' => route('tracker.server.show', $server->id),
            // Lange verschwundene und abgewiesene Server helfen niemandem mehr
            'robots' => self::serverWorthShowing($server) ? null : 'noindex,follow',
            'breadcrumbs' => [[__('messages.home'), route('home')], [__('messages.tracker'), route('tracker.index')], [__('messages.server_browser'), route('tracker.servers')], [$name, route('tracker.server.show', $server->id)]],
        ];
    }

    /** Weiter gefasst als die Sitemap (SitemapBuilder::servers), die nur gut besuchte Server nennt */
    public static function serverWorthShowing(TrackerServer $server): bool
    {
        return in_array($server->status, ['active', 'pending'], true) && filled($server->hostname_clean) && ! $server->is_private
            && $server->last_seen_at && $server->last_seen_at->gt(now()->subDays(30));
    }

    public static function forPlayer(TrackerPlayer $player): array
    {
        $name = trim((string) ($player->name_clean ?: __('site.player')));

        return [
            'title' => __('seo.player_title', ['name' => $name]),
            'description' => __('seo.player_text', ['name' => $name]),
            'canonical' => route('tracker.player.show', $player->id),
            // Versteckte und gesperrte Profile, Bots und zusammengelegte Spieler gehören nicht in Suchmaschinen
            'robots' => $player->status === 'active' && ! $player->is_bot && ! $player->merged_into ? null : 'noindex,nofollow',
        ];
    }

    /** /clan/5 und /clan/kurzname zeigen denselben Clan: Mit eigener Seite zählt der Kurzname, sonst die Nummer. */
    public static function forClan(TrackerClan $clan, ?Clan $registered): array
    {
        $tag = trim((string) ($registered?->tag ?: $clan->tag_clean));
        $name = trim((string) ($registered?->name ?: $clan->name));
        $label = match (true) {
            $name === '' => $tag, $tag === '', $name === $tag => $name, default => "[{$tag}] {$name}",
        };
        $slug = (string) $registered?->slug;
        $url = route('clan.show', preg_match('/^(?!\d+$)[A-Za-z0-9_-]+$/D', $slug) ? $slug : $clan->id);

        return [
            'title' => __('seo.clan_title', ['name' => $label]),
            'description' => ($registered?->description ? self::excerpt(BBCode::parse($registered->description)) : null) ?? __('seo.clan_text', ['name' => $label]),
            'canonical' => $url,
            'breadcrumbs' => [[__('messages.home'), route('home')], [__('messages.tracker'), route('tracker.index')], [__('messages.clans_card'), route('tracker.clans')], [$label, $url]],
        ];
    }

    public static function forDemo(Demo $demo): array
    {
        $game = FileSeo::game($demo->game);
        $details = implode(' · ', array_filter([
            $demo->team_axis && $demo->team_allies ? "{$demo->team_axis} – {$demo->team_allies}" : null,
            $demo->map_name ? __('seo.d_map', ['map' => $demo->map_name]) : null,
            $demo->mod_name ? __('seo.d_mod', ['mod' => $demo->mod_name]) : null,
            $demo->match_format, $demo->match_date?->format('d.m.Y'), $demo->file_size ? $demo->file_size_formatted : null,
        ]));

        return [
            'title' => __('seo.demo_title', ['title' => $demo->title, 'game' => mb_strlen($demo->title) > 25 ? FileSeo::game($demo->game, true) : $game]),
            'description' => Str::limit(trim(__('seo.demo_text', ['title' => $demo->title, 'game' => $game, 'details' => $details])), 158, '…', true),
            'canonical' => route('demos.show', $demo),
            'image' => $demo->primary_image_url,
            'breadcrumbs' => [[__('messages.home'), route('home')], [__('site.demos'), route('demos.index')], [$demo->title, route('demos.show', $demo)]],
        ];
    }

    public static function forLua(LuaScript $script): array
    {
        return [
            'title' => $script->title.' – '.__('seo.kind_lua'),
            'description' => self::excerpt($script->description),
            'canonical' => route('lua.show', $script),
            'breadcrumbs' => [[__('messages.home'), route('home')], [__('site.lua_scripts'), route('lua.index')], [$script->title, route('lua.show', $script)]],
        ];
    }

    public static function forTutorial(Tutorial $tutorial): array
    {
        $url = route('tutorials.show', $tutorial->slug);
        $description = self::excerpt($tutorial->excerpt ?: $tutorial->content);

        return [
            'title' => $tutorial->title,
            'description' => $description,
            'canonical' => $url,
            'og:type' => 'article',
            'breadcrumbs' => [[__('messages.home'), route('home')], [__('site.tutorials'), route('tutorials.index')], [$tutorial->title, $url]],
            'schema' => [StructuredData::article('Article', $tutorial->title, $description, $url, $tutorial->published_at, null, $tutorial->user?->display_name)],
        ];
    }
}
