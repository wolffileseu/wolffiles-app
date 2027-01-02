<?php

use App\Console\Commands\SeoIndexNow;
use App\Http\Middleware\TrackUserActivity;
use App\Models\File;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\Tracker\TrackerPlayer;
use App\Models\Tracker\TrackerServer;
use App\Models\WikiArticle;
use App\Services\SeoService;
use App\Services\SitemapBuilder;
use App\Support\FileSeo;
use App\Support\Locales;
use App\Support\RelatedFiles;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File as Disk;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

const GOOGLEBOT = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

/** Alle Tabellen aus den Migrationen; was SQLite nicht kann (Volltext, MODIFY), entfällt. */
beforeEach(function () {
    foreach (glob(database_path('migrations/*.php')) as $file) {
        try {
            $code = preg_replace('/^\s*\$table->fullText\(.*$/m', '', file_get_contents($file), -1, $changed);
            ($changed ? eval(preg_replace('/^<\?php/', '', $code)) : require $file)->up();
        } catch (Throwable) {
        }
    }
    config(['app.url' => 'https://wolffiles.eu']);
    Storage::fake('s3');
    $this->withoutVite()->withoutMiddleware(TrackUserActivity::class);
    $this->store = sys_get_temp_dir().'/seo-test-'.bin2hex(random_bytes(6));
    foreach (['framework/views', 'framework/cache', 'logs', 'app'] as $dir) {
        mkdir("{$this->store}/{$dir}", 0777, true);
    }
    app()->useStoragePath($this->store);

    DB::table('users')->insert(['id' => 1, 'name' => 'Anna', 'email' => 'a@example.com', 'password' => 'x']);
    DB::table('categories')->insert(['id' => 1, 'name' => 'Wolfenstein: Enemy Territory', 'slug' => 'et', 'is_active' => 1]);
    foreach ([10 => ['Maps', 'maps', 1], 11 => ['Mods', 'mods', 1], 12 => ['Leer', 'leer', 1]] as $id => [$name, $slug, $parent]) {
        DB::table('categories')->insert(['id' => $id, 'name' => $name, 'slug' => $slug, 'parent_id' => $parent, 'is_active' => 1]);
    }
});

afterEach(fn () => Disk::deleteDirectory($this->store));

function seoFile(array $with = []): File
{
    static $n = 0;
    $n++;
    $id = DB::table('files')->insertGetId($with + ['title' => "Datei {$n}", 'slug' => $with['slug'] ?? "datei-{$n}", 'status' => 'approved', 'category_id' => 10, 'user_id' => 1, 'game' => 'ET',
        'file_path' => 'x.pk3', 'file_name' => "x{$n}.pk3", 'file_extension' => 'pk3', 'file_size' => 5_000_000, 'file_hash' => (string) $n, 'mime_type' => 'application/zip',
        'published_at' => '2026-03-01 10:00:00', 'created_at' => '2026-03-01 10:00:00', 'updated_at' => '2026-03-01 10:00:00']);

    return File::findOrFail($id);
}

function seoHead(string $html): array
{
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8">'.$html);
    $x = new DOMXPath($dom);
    $one = fn (string $q) => $x->query($q)->item(0)?->nodeValue;
    $links = [];
    foreach ($x->query('//link[@hreflang]') as $link) {
        $links[$link->getAttribute('hreflang')] = $link->getAttribute('href');
    }

    return ['title' => $one('//title'), 'description' => $one('//meta[@name="description"]/@content'), 'canonical' => $one('//link[@rel="canonical"]/@href'),
        'robots' => $one('//meta[@name="robots"]/@content'), 'og' => $one('//meta[@property="og:description"]/@content'), 'twitter' => $one('//meta[@name="twitter:description"]/@content'),
        'image' => $one('//meta[@property="og:image"]/@content'), 'url' => $one('//meta[@property="og:url"]/@content'), 'links' => $links, 'canonicals' => $x->query('//link[@rel="canonical"]')->length, 'titles' => $x->query('//head/title')->length,
        'schema' => collect(iterator_to_array($x->query('//script[@type="application/ld+json"]')))->map(fn ($s) => json_decode($s->nodeValue, true, 512, JSON_THROW_ON_ERROR))->keyBy('@type')->all()];
}

$head = fn ($test, string $url, array $headers = ['User-Agent' => GOOGLEBOT], int $status = 200) => seoHead($test->get('https://wolffiles.eu'.$url, $headers)->assertStatus($status)->getContent());

it('writes a title, a description from real data and the same text for shared links', function () use ($head) {
    $file = seoFile(['title' => 'Caen 4', 'slug' => 'caen-4', 'original_author' => 'Marko', 'map_type' => 'objective', 'map_name' => 'caen4',
        'objectives' => json_encode(['en' => ['allies' => ['Destroy the tank']], 'de' => ['allies' => ['Den Panzer zerstören']]])]);
    DB::table('file_screenshots')->insert([['file_id' => $file->id, 'path' => 'a.jpg', 'is_primary' => 1], ['file_id' => $file->id, 'path' => 'b.jpg', 'is_primary' => 0]]);

    $page = $head($this, '/files/caen-4');
    expect($page['title'])->toBe('Caen 4 – Wolfenstein: Enemy Territory Map Download')
        ->and($page['description'])->toContain('Caen 4: map for Wolfenstein: Enemy Territory by Marko.')->and(mb_strlen($page['description']))->toBeLessThanOrEqual(160)
        ->and($page['og'])->toBe($page['description'])->and($page['twitter'])->toBe($page['description'])
        ->and($page['canonicals'])->toBe(1)->and($page['titles'])->toBe(1)->and($page['robots'])->toBeNull()
        ->and($page['canonical'])->toBe('https://wolffiles.eu/files/caen-4')
        ->and($page['links'])->toBe(['en' => 'https://wolffiles.eu/files/caen-4', 'de' => 'https://wolffiles.eu/files/caen-4?lang=de', 'x-default' => 'https://wolffiles.eu/files/caen-4']);
    $this->get('/files/caen-4?lang=de')->assertSee('Spielart')->assertSee('2 Screenshots')->assertSee('Den Panzer zerstören')->assertSee('fetchpriority="high"', false);

    $german = $head($this, '/files/caen-4?lang=de');
    expect($german['canonical'])->toBe('https://wolffiles.eu/files/caen-4?lang=de')->and($german['description'])->toContain('Map für')
        // Französisch gibt es nicht wirklich: dieselbe Hauptadresse
        ->and($head($this, '/files/caen-4?lang=fr')['canonical'])->toBe('https://wolffiles.eu/files/caen-4')
        ->and($head($this, '/files/caen-4?lang=en')['canonical'])->toBe('https://wolffiles.eu/files/caen-4');
});

it('uses the own description when it says something', function () use ($head) {
    $long = 'A large city map with a bridge, two flags and a tank that the Allies have to escort to the town hall.';
    seoFile(['title' => 'Bridge', 'slug' => 'bridge', 'description' => "<b>{$long}</b>"]);
    seoFile(['title' => 'Kurz', 'slug' => 'kurz', 'description' => 'Have fun']);

    $page = $head($this, '/files/bridge');
    expect($page['description'])->toStartWith('Bridge: A large city map')->and($page['links'])->toBe([]);
    $this->get('/files/kurz?lang=en')->assertSee('Have fun')->assertSee('Kurz: map for Wolfenstein: Enemy Territory.');
});

it('tells files with the same title apart', function () {
    $a = seoFile(['title' => 'Oasis', 'version' => '1.0']);
    $b = seoFile(['title' => 'Oasis', 'version' => '2.0']);
    $c = seoFile(['title' => 'Oasis', 'original_author' => 'Kevin']);
    $d = seoFile(['title' => 'Beach', 'version' => '3']);
    $rtcw = seoFile(['title' => str_repeat('Langer Name ', 3), 'game' => 'RtCW']);

    expect(FileSeo::name($a))->toBe('Oasis v1.0')->and(FileSeo::name($b))->toBe('Oasis v2.0')->and(FileSeo::name($c))->toBe('Oasis (Kevin)')->and(FileSeo::name($d))->toBe('Beach')
        ->and(collect([$a, $b, $c])->map(FileSeo::title(...))->unique()->count())->toBe(3)
        ->and(collect([$a, $b, $c])->map(FileSeo::description(...))->unique()->count())->toBe(3)
        ->and(FileSeo::title($rtcw))->toContain('RtCW');
});

it('gives a crawler the same language for a url, whatever its cookie says', function () use ($head) {
    seoFile(['title' => 'Oasis', 'slug' => 'oasis']);
    $german = ['User-Agent' => GOOGLEBOT, 'Accept-Language' => 'de'];
    expect($head($this->withUnencryptedCookie('locale', 'de')->withSession(['locale' => 'de']), '/files/oasis', $german)['title'])->toBe('Oasis – Wolfenstein: Enemy Territory Map Download');
    $response = $this->get('/files/oasis', $german);
    expect(collect($response->headers->getCookies())->map->getName())->not->toContain('locale')
        ->and(app()->getLocale())->toBe('en')
        ->and(Locales::isCrawler('Mozilla/5.0 (X11; Linux x86_64) Chrome/130 Safari/537.36'))->toBeFalse()
        ->and(Locales::isCrawler('Mozilla/5.0 (Linux; Android 9; CUBOT KING KONG) Chrome/130'))->toBeFalse();
});

it('keeps filters and empty lists out of the index, pages stay', function () use ($head) {
    foreach (range(1, 26) as $i) {
        seoFile();
    }
    $list = $head($this, '/files');
    expect($list['title'])->toContain('Enemy Territory')->and($list['canonical'])->toBe('https://wolffiles.eu/files')->and($list['robots'])->toBeNull()->and($list['links'])->toHaveCount(9);

    $second = $head($this, '/files?page=2&sort=downloads');
    expect($second['canonical'])->toBe('https://wolffiles.eu/files?page=2')->and($second['robots'])->toBeNull()->and($second['title'])->toContain('Page 2')->and($second['links'])->toBe([]);

    $filtered = $head($this, '/files?game=ET');
    expect($filtered['robots'])->toBe('noindex,follow')->and($filtered['canonical'])->toBeNull()->and($filtered['url'])->toBe('https://wolffiles.eu/files')->and($filtered['links'])->toBe([])
        ->and($head($this, '/files?search=gibtsnicht')['robots'])->toBe('noindex,follow')
        ->and($head($this, '/search?q=x')['robots'])->toBe('noindex,follow')
        ->and($head($this, '/files?utm_source=x&sort=')['robots'])->toBeNull();

    $category = $head($this, '/categories/10');
    expect($category['title'])->toBe('Maps for Wolfenstein: Enemy Territory – Download')->and($category['description'])->toContain('26')->and($category['robots'])->toBeNull()
        ->and($head($this, '/categories/10?type=ctf')['robots'])->toBe('noindex,follow')
        ->and($head($this, '/categories/12')['robots'])->toBe('noindex,follow')
        ->and($head($this, '/categories/10?lang=de')['canonical'])->toBe('https://wolffiles.eu/categories/10?lang=de');
});

it('has its own title and text on every overview page', function () {
    $seen = [];
    foreach (Locales::site() as $locale) {
        app()->setLocale($locale);
        foreach (SeoService::PAGES as $page) {
            $title = __("seo.{$page}_title");
            expect(mb_strlen($title))->toBeLessThanOrEqual(65, $title)->and(mb_strlen(__("seo.{$page}_text")))->toBeLessThanOrEqual(175);
            $seen[$locale][] = $title;
        }
        expect(array_unique($seen[$locale]))->toHaveCount(count(SeoService::PAGES));
    }
});

it('shows the home page with search box, verification and no "Home"', function () use ($head) {
    $page = $head($this, '/');
    expect($page['title'])->toStartWith('Wolffiles.eu – ')->and($page['canonical'])->toBe('https://wolffiles.eu/')
        ->and($page['schema']['WebSite']['potentialAction']['target']['urlTemplate'])->toBe('https://wolffiles.eu/files?search={search_term_string}');
    $this->get('/')->assertDontSee('google-site-verification')->assertDontSee('msvalidate');
    config(['seo.google_verification' => 'abc"x', 'seo.bing_verification' => 'DEF']);
    $this->get('/')->assertSee('content="abc&quot;x"', false)->assertSee('name="msvalidate.01" content="DEF"', false);
});

it('describes a file truthfully and cannot be broken out of', function () use ($head) {
    $evil = seoFile(['title' => 'X </script><script>alert(1)</script>', 'slug' => 'evil', 'category_id' => 11, 'version' => '1.2', 'released' => '2008-05', 'released_approx' => 0]);
    $html = $this->get('/files/evil', ['User-Agent' => GOOGLEBOT])->assertOk()->assertDontSee('<script>alert(1)', false)->getContent();
    $schema = seoHead($html)['schema'];
    expect($schema['SoftwareApplication'])->toMatchArray(['name' => $evil->title, 'softwareVersion' => '1.2', 'datePublished' => '2008-05'])->not->toHaveKeys(['aggregateRating', 'author', 'image'])
        ->and(array_column($schema['BreadcrumbList']['itemListElement'], 'position'))->toBe([1, 2, 3, 4, 5])
        ->and($schema)->not->toHaveKey('VideoObject');

    seoFile(['title' => 'Rated', 'slug' => 'rated', 'rating_count' => 3, 'average_rating' => 4.5, 'youtube_id' => 'OVtWwuhQvao']);
    $schema = $head($this, '/files/rated')['schema'];
    expect($schema['MediaObject']['aggregateRating']['ratingCount'])->toBe(3)->and($schema['MediaObject'])->toHaveKey('contentSize')->and($schema)->not->toHaveKey('VideoObject'); // Datum unbekannt
    DB::table('files')->where('slug', 'rated')->update(['youtube_published_at' => '2026-02-01 12:00:00']);
    expect($head($this, '/files/rated')['schema']['VideoObject'])->toHaveKeys(['name', 'description', 'thumbnailUrl', 'uploadDate', 'embedUrl']);
});

it('answers missing pages with 404, noindex and no canonical', function () use ($head) {
    foreach (['/files/gibtsnicht', '/gibts/nicht', '/wiki/gibtsnicht'] as $url) {
        $page = $head($this, $url, status: 404);
        expect($page['robots'])->toBe('noindex,follow')->and($page['canonical'])->toBeNull()->and($page['links'])->toBe([]);
    }
    seoFile(['slug' => 'wartet', 'status' => 'pending']);
    $this->get('/files/wartet')->assertNotFound();
});

it('describes forum threads under their right address', function () use ($head) {
    DB::table('forum_categories')->insert([['id' => 1, 'name' => 'Mapping', 'slug' => 'mapping'], ['id' => 2, 'name' => 'Anderes', 'slug' => 'anderes']]);
    $thread = ForumThread::create(['forum_category_id' => 1, 'user_id' => 1, 'title' => 'How do I compile?', 'slug' => 'compile', 'posts_count' => 2, 'last_post_at' => '2026-05-01 00:00:00']);
    foreach (['[b]My[/b] map does not compile.', '[quote=Anna]My map[/quote]Use q3map2.'] as $i => $body) {
        ForumPost::create(['forum_thread_id' => $thread->id, 'user_id' => 1, 'body' => $body])->forceFill(['created_at' => "2026-05-01 0{$i}:00:00"])->save();
    }
    $page = $head($this, '/forum/anderes/compile');
    $post = $page['schema']['DiscussionForumPosting'];
    expect($page['canonical'])->toBe('https://wolffiles.eu/forum/mapping/compile')->and($page['title'])->toBe('How do I compile? – Forum – Wolffiles.eu')
        ->and($page['description'])->toBe('My map does not compile.')
        ->and($post['text'])->toBe('My map does not compile.')->and($post['comment'])->toHaveCount(1)->and($post['comment'][0]['text'])->toBe('Use q3map2.');
    expect($head($this, '/forum')['title'])->toContain('Forum')->and($head($this, '/forum/mapping')['title'])->toStartWith('Mapping – ');
});

it('hides players who hid their profile and servers that are gone', function () {
    $player = fn (array $with) => SeoService::forPlayer((new TrackerPlayer)->forceFill($with + ['id' => 1, 'name_clean' => 'Bob', 'status' => 'active']));
    expect($player([])['robots'])->toBeNull()->and($player(['status' => 'hidden'])['robots'])->toContain('noindex')->and($player(['is_bot' => true])['robots'])->toContain('noindex')->and($player(['merged_into' => 2])['robots'])->toContain('noindex');
    $server = fn (array $with) => SeoService::forServer((new TrackerServer)->forceFill($with + ['id' => 5, 'hostname_clean' => 'Fun', 'status' => 'active', 'last_seen_at' => now(), 'ip' => '1.2.3.4', 'port' => 27960]));
    expect($server([])['robots'])->toBeNull()->and($server([])['canonical'])->toEndWith('/5')->and($server(['last_seen_at' => now()->subYear()])['robots'])->toContain('noindex')->and($server(['is_private' => true])['robots'])->toContain('noindex');
});

// ------------------------------------------------------------ Sitemap

it('builds a sitemap in parts with true dates, pictures and videos', function () {
    $old = seoFile(['title' => 'Alt', 'slug' => 'alt', 'youtube_id' => 'OVtWwuhQvao', 'objectives' => json_encode(['de' => ['allies' => ['Panzer']]])]);
    DB::table('file_screenshots')->insert(['file_id' => $old->id, 'path' => 'a&b.jpg', 'is_primary' => 1]);
    seoFile(['title' => 'Wartet', 'slug' => 'wartet', 'status' => 'pending']);
    seoFile(['title' => 'Symbol', 'slug' => 'symbol', 'has_historical_symbols' => 1, 'youtube_id' => 'aaaaaaaaaaa']);
    DB::table('tracker_players')->insert(['id' => 1, 'guid_hash' => 'x', 'name' => 'Bob', 'name_clean' => 'Bob']);
    $this->get('/files/alt'); // Aufrufe ändern kein Datum
    $old->refresh()->incrementDownloads();

    expect(Artisan::call('sitemap:build'))->toBe(0);
    $index = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=utf-8')->getContent();
    expect($index)->toContain('<loc>https://wolffiles.eu/sitemaps/files-1.xml</loc>', '<lastmod>2026-03-01T10:00:00+00:00</lastmod>')->not->toContain('servers.xml');

    $response = $this->get('/sitemaps/files-1.xml')->assertOk();
    $xml = $response->getContent();
    $all = implode('', array_map(file_get_contents(...), glob(SitemapBuilder::dir().'/*.xml')));
    foreach (glob(SitemapBuilder::dir().'/*.xml') as $file) {
        expect(simplexml_load_file($file))->not->toBeFalse();
    }
    expect($xml)->toContain('<loc>https://wolffiles.eu/files/alt</loc><lastmod>2026-03-01T10:00:00+00:00</lastmod>', '<loc>https://wolffiles.eu/files/alt?lang=de</loc>', 'a&amp;b.jpg', 'hreflang="x-default"', 'https://i.ytimg.com/vi/OVtWwuhQvao/hqdefault.jpg', '<video:player_loc>')
        ->not->toContain('wartet')->not->toContain('aaaaaaaaaaa')->not->toContain('publication_date')
        ->and($all)->toContain('<loc>https://wolffiles.eu/</loc>', '<loc>https://wolffiles.eu/categories/10</loc>')->not->toContain('/categories/12')->not->toContain('/tracker/player/')
        ->and(glob(storage_path('app/sitemap.*')))->toBe([]);

    $this->get('/sitemaps/files-1.xml', ['If-None-Match' => $response->headers->get('ETag')])->assertStatus(304);
    $this->get('/sitemaps/gibtsnicht.xml')->assertNotFound();
    $this->get('/sitemaps/../index.xml')->assertNotFound();
});

it('lists the servers people really play on', function () {
    DB::table('tracker_games')->insertOrIgnore(['id' => 2, 'name' => 'ET Legacy', 'slug' => 'etl', 'short_name' => 'ETL', 'protocol_version' => 84, 'default_port' => 27960]);
    foreach ([21 => [30, 0, 0], 22 => [2, 0, 0], 23 => [30, 1, 0], 24 => [30, 0, 30]] as $id => [$players, $private, $days]) {
        DB::table('tracker_servers')->insert(['id' => $id, 'game_id' => 2, 'ip' => "10.0.0.{$id}", 'port' => 27960, 'hostname' => 'S', 'hostname_clean' => 'S', 'slug' => "s{$id}", 'is_private' => $private, 'status' => 'active', 'last_seen_at' => now()->subDays($days)]);
        DB::table('tracker_server_rankings')->insert(['server_id' => $id, 'game_id' => 2, 'rank' => $id, 'total_in_game' => 4, 'avg_players_30d' => 1, 'polls_counted' => 9, 'unique_players_30d' => $players, 'computed_at' => now()]);
    }
    Artisan::call('sitemap:build');
    $xml = file_get_contents(SitemapBuilder::dir().'/servers.xml');
    expect(substr_count($xml, '<loc>'))->toBe(1)->and($xml)->toContain('21');
});

it('never builds the sitemap inside a visit and clears what a killed run left', function () {
    seoFile();
    $this->get('/sitemap.xml')->assertStatus(503)->assertHeader('Retry-After', '3600');
    expect(SitemapBuilder::dir().'/index.xml')->not->toBeFile();

    mkdir($old = SitemapBuilder::dir().'.dead');
    mkdir($running = SitemapBuilder::dir().'.beef');
    touch($old, time() - 7200);
    Artisan::call('sitemap:build');
    $this->get('/sitemap.xml')->assertOk();
    expect(is_dir($old))->toBeFalse()->and(is_dir($running))->toBeTrue();
});

it('lists every language of a wiki article in the sitemap', function () {
    $article = fn (string $slug, string $status = 'published') => WikiArticle::create(['title' => $slug, 'slug' => $slug, 'locale' => 'de', 'wikitext' => 'Text', 'user_id' => 1, 'status' => $status, 'published_at' => now()]);
    $article('oasis')->writeText('en', ['title' => 'Oasis', 'wikitext' => 'English']);
    $article('nur-deutsch');
    $article('entwurf', 'draft');
    app(SitemapBuilder::class)->build();
    expect(file_get_contents(SitemapBuilder::dir().'/wiki.xml'))->toContain('/wiki/oasis?lang=de</loc>', '/wiki/oasis</loc>', 'hreflang="en"', '/wiki/nur-deutsch</loc>')->not->toContain('entwurf')->not->toContain('lang=en');
});

// ------------------------------------------------------------ Adressen, robots.txt, IndexNow

it('sends www and index.php to the main address and nothing else', function () {
    seoFile(['slug' => 'oasis']);
    $to = fn (string $url, string $method = 'GET') => $this->call($method, $url)->headers->get('Location');
    expect($to('https://www.wolffiles.eu/files?page=2&x=a%20b'))->toBe('https://wolffiles.eu/files?page=2&x=a%20b')
        ->and($to('https://www.wolffiles.eu/'))->toBe('https://wolffiles.eu/')
        ->and($to('https://wolffiles.eu/index.php'))->toBe('https://wolffiles.eu/')
        ->and($to('https://wolffiles.eu/index.php/files/oasis'))->toBe('https://wolffiles.eu/files/oasis')
        ->and($to('https://www.wolffiles.eu//evil.example/x'))->toStartWith('https://wolffiles.eu/evil.example')
        ->and($to('https://wolffiles.eu/index.php//evil.example'))->toStartWith('https://wolffiles.eu/evil.example')
        ->and($this->get('https://www.wolffiles.eu/files')->getStatusCode())->toBe(301);

    foreach (['https://wolffiles.eu/files', 'https://admin.wolffiles.eu/index.php', 'https://dl.wolffiles.eu/index.php', 'https://www.example.com/files', 'https://www.wolffiles.eu/api/v1/gibtsnicht', 'https://wolffiles.eu/index.php/api/v1/gibtsnicht'] as $url) {
        expect($this->get($url)->getStatusCode())->not->toBe(301, $url);
    }
    expect($this->call('POST', 'https://www.wolffiles.eu/donate/paypal-ipn')->getStatusCode())->not->toBe(301);
});

it('lets the big search engines read without waiting and keeps the other rules', function () {
    $groups = collect(preg_split('/\n\s*\n/', file_get_contents(public_path('robots.txt'))));
    $search = $groups->first(fn ($g) => str_contains($g, 'Googlebot'));
    expect($search)->toContain('Bingbot', 'DuckDuckBot', 'Disallow: /admin/', 'Disallow: /servers?', 'Allow: /servers?lang=')->not->toContain('Crawl-delay')->not->toContain('/build')->not->toContain('/css')
        ->and($groups->first(fn ($g) => str_contains($g, 'User-agent: *')))->toContain('Crawl-delay: 10')
        ->and($groups->last())->toContain('Sitemap: https://wolffiles.eu/sitemap.xml');

    // Wie Google: die längste passende Regel gewinnt
    $allowed = function (string $group, string $path): bool {
        preg_match_all('/^(Allow|Disallow): (\S+)$/m', $group, $rules, PREG_SET_ORDER);
        $hits = array_filter($rules, fn ($r) => preg_match('~^'.str_replace('\*', '.*', preg_quote($r[2], '~')).'~', $path));
        usort($hits, fn ($a, $b) => strlen($b[2]) <=> strlen($a[2]));

        return ! $hits || $hits[0][1] === 'Allow';
    };
    foreach ([$search, $groups->first(fn ($g) => str_contains($g, 'User-agent: *'))] as $group) {
        foreach (['/servers', '/players'] as $list) {
            expect($allowed($group, $list))->toBeTrue()->and($allowed($group, "{$list}?lang=de"))->toBeTrue()
                ->and($allowed($group, "{$list}?lang=de&sort=score"))->toBeFalse()->and($allowed($group, "{$list}?page=3"))->toBeFalse()->and($allowed($group, "{$list}?sort=score&lang=de"))->toBeFalse();
        }
        foreach (['/', '/files', '/files?page=2', '/files?lang=de', '/files/oasis', '/files/oasis?lang=de', '/categories/10', '/categories/10?type=hns', '/wiki/trickjump?lang=de', '/players/12', '/servers/12', '/testserver', '/sitemap.xml'] as $open) {
            expect($allowed($group, $open))->toBeTrue($open);
        }
        foreach (['/files?sort=rating&tag=final&lang=fi', '/files?tag=frag', '/files?lang=de&sort=newest&page=3', '/search?tag=a', '/players/12/servers?sort=x', '/testserver/launch?map=oasis', '/tracker/player/12/embed?variant=2', '/tracker/server/5/embed', '/tracker/servers/5/live'] as $closed) {
            expect($allowed($group, $closed))->toBeFalse($closed);
        }
    }
});

it('reports to IndexNow only with a key and only by hand', function () {
    seoFile(['slug' => 'neu', 'published_at' => now()]);
    seoFile(['slug' => 'alt']);
    Http::fake(['*' => Http::response('', 202)]);
    Http::preventStrayRequests();

    expect(Artisan::call('seo:indexnow'))->toBe(0);
    $this->get('/indexnow.txt')->assertNotFound();
    config(['seo.indexnow_key' => 'zu kurz!']);
    expect(SeoIndexNow::key())->toBeNull();
    Http::assertNothingSent();

    config(['seo.indexnow_key' => str_repeat('test', 3)]);
    Artisan::call('seo:indexnow', ['--dry-run' => true]);
    Http::assertNothingSent();
    expect(Artisan::call('seo:indexnow'))->toBe(0)->and(trim($this->get('/indexnow.txt')->assertOk()->getContent()))->toBe(str_repeat('test', 3));
    Http::assertSent(fn ($request) => $request['urlList'] === ['https://wolffiles.eu/files/neu'] && $request['host'] === 'wolffiles.eu' && $request['keyLocation'] === 'https://wolffiles.eu/indexnow.txt');
    expect(collect(app(Schedule::class)->events())->pluck('command')->implode(' '))->toContain('sitemap:build')->not->toContain('indexnow');
});

// ------------------------------------------------------------ Verweise zwischen den Seiten

it('links the series, the author and neighbours, nothing twice', function () {
    $caen = seoFile(['title' => 'Caen 2', 'original_author' => 'Marko']);
    $four = seoFile(['title' => 'Caen 4', 'original_author' => 'Marko']);
    seoFile(['title' => 'Caenfield', 'original_author' => 'unknown']);
    $other = seoFile(['title' => 'Strand', 'original_author' => 'Marko', 'category_id' => 11]);
    $hidden = seoFile(['title' => 'Caen 3', 'status' => 'pending']);

    $groups = collect(RelatedFiles::groups($caen))->map(fn ($g) => $g['files']->pluck('id')->all());
    expect($groups[0])->toBe([$four->id])->and($groups[1])->toBe([$other->id])->and($groups->flatten()->duplicates())->toBeEmpty()->and($groups->flatten())->not->toContain($hidden->id);

    DB::enableQueryLog();
    RelatedFiles::groups($caen);
    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(2); // der Rest ist gemerkt
});

it('connects a map with its wiki article in both directions', function () {
    seoFile(['title' => 'Oasis', 'slug' => 'oasis-map', 'map_name' => 'oasis']);
    WikiArticle::create(['title' => 'Oasis', 'slug' => 'oasis', 'locale' => 'en', 'wikitext' => 'Text', 'user_id' => 1, 'status' => 'published', 'published_at' => now()]);
    $this->get('/files/oasis-map')->assertOk()->assertSee('/wiki/oasis"', false);
    $wiki = $this->get('/wiki/oasis?lang=en')->assertOk()->assertSee('/files/oasis-map"', false);
    expect(seoHead($wiki->getContent()))->title->toBe('Oasis – Enemy Territory & RtCW Wiki – Wolffiles.eu')->schema->toHaveKeys(['Article', 'BreadcrumbList']);
});

// ------------------------------------------------------------ Eine Seite, eine Adresse

it('never changes the address of a file that is online', function () use ($head) {
    $file = seoFile(['title' => 'Oasis', 'slug' => 'oasis-2']); // „oasis“ ist inzwischen wieder frei
    expect($head($this, '/files/oasis-2')['canonical'])->toBe('https://wolffiles.eu/files/oasis-2');
    $file->incrementDownloads();
    $file->recalculateRating();
    $file->update(['title' => 'Oasis Final']);
    expect($file->fresh())->slug->toBe('oasis-2')->view_count->toBe(1)->download_count->toBe(1)->title->toBe('Oasis Final');
    $file->update(['slug' => 'von-hand']);
    expect($file->fresh()->slug)->toBe('von-hand');
    $file->update(['slug' => '']);
    expect($file->fresh()->slug)->toBe('oasis-final');

    // Vor der Freigabe zählt der berichtigte Titel
    $pending = seoFile(['title' => 'mp_x', 'slug' => 'mp-x', 'status' => 'pending']);
    $pending->update(['title' => 'Strand', 'status' => 'approved']);
    expect($pending->fresh()->slug)->toBe('strand');
});

it('has one address for each language of a wiki article', function () use ($head) {
    $make = fn (string $slug, string $locale) => WikiArticle::create(['title' => $slug, 'slug' => $slug, 'locale' => $locale, 'wikitext' => "Text {$locale}", 'user_id' => 1, 'status' => 'published', 'published_at' => now()]);
    $make('oasis', 'de')->writeText('en', ['title' => 'Oasis', 'wikitext' => 'English']);
    $make('only-english', 'en');
    $make('ohne-englisch', 'de')->writeText('fr', ['title' => 'Sans', 'wikitext' => 'Texte']);
    $at = 'https://wolffiles.eu/wiki/';
    $links = ['de' => $at.'oasis?lang=de', 'en' => $at.'oasis', 'x-default' => $at.'oasis'];

    foreach (['' => '', '?lang=en' => '', '?lang=de' => '?lang=de', '?locale=de' => '?lang=de', '?lang=fr' => ''] as $query => $own) {
        $page = $head($this, "/wiki/oasis{$query}");
        expect($page['canonical'])->toBe("{$at}oasis{$own}", $query)->and($page['links'])->toEqual($links)
            ->and($page['schema']['Article'])->toMatchArray(['url' => $page['canonical'], 'mainEntityOfPage' => $page['canonical']]);
    }
    expect($head($this, '/wiki/only-english?lang=de'))->canonical->toBe($at.'only-english')->links->toBe([])
        ->and($head($this, '/wiki/ohne-englisch?lang=en')['canonical'])->toBe($at.'ohne-englisch')
        ->and($head($this, '/wiki/ohne-englisch?lang=fr'))->canonical->toBe($at.'ohne-englisch?lang=fr')->links->toEqual(['de' => $at.'ohne-englisch', 'fr' => $at.'ohne-englisch?lang=fr', 'x-default' => $at.'ohne-englisch']);

    app(SitemapBuilder::class)->build();
    $sitemap = simplexml_load_file(SitemapBuilder::dir().'/wiki.xml');
    foreach ($sitemap->url as $url) {
        $path = substr((string) $url->loc, strlen('https://wolffiles.eu'));
        expect($head($this, $path)['canonical'])->toBe((string) $url->loc);
    }
});

it('counts pages only where there are some', function () use ($head) {
    seoFile();
    foreach (['/' => '/', '/tracker' => '/tracker', '/statistics' => '/statistics'] as $url => $own) {
        $page = $head($this, "{$url}?page=3");
        expect($page['canonical'])->toBe('https://wolffiles.eu'.$own)->and($page['title'])->not->toContain('3');
    }
    foreach (['/categories/10?page=99', '/files?page=99'] as $url) {
        expect($head($this, $url))->robots->toBe('noindex,follow')->canonical->toBeNull();
    }
    expect($head($this, '/login')['canonical'])->toBeNull();
});

it('lets search engines follow real language versions only', function () {
    seoFile();
    $rel = fn (string $url, string $lang) => preg_match('/<a href="[^"]*lang='.$lang.'"([^>]*)class="flex items-center gap-3/', $this->get($url, ['User-Agent' => GOOGLEBOT])->assertOk()->getContent(), $m) ? trim($m[1]) : 'fehlt';
    expect($rel('/files', 'de'))->toBe('')->and($rel('/files', 'en'))->toBe('rel="nofollow"') // Englisch steht unter der kurzen Adresse
        ->and($rel('/files?sort=downloads', 'de'))->toBe('rel="nofollow"')->and($rel('/login', 'de'))->toBe('rel="nofollow"');
});

it('gives a clan one address, whether opened by number or name', function () use ($head) {
    DB::table('tracker_clans')->insert([['id' => 5, 'tag' => 'A', 'tag_clean' => 'A', 'name' => 'Alpha'], ['id' => 6, 'tag' => 'B', 'tag_clean' => 'B', 'name' => null]]);
    DB::table('clans')->insert(['id' => 1, 'name' => 'Alpha', 'tag' => 'A', 'slug' => 'alpha', 'tracker_clan_id' => 5]);
    foreach (['/clan/5', '/clan/alpha'] as $url) {
        expect($head($this, $url))->canonical->toBe('https://wolffiles.eu/clan/alpha')->title->toBe('[A] Alpha – Enemy Territory & RtCW Clan – Wolffiles.eu')->description->toContain('[A] Alpha')->schema->toHaveKey('BreadcrumbList');
    }
    expect($head($this, '/clan/6'))->canonical->toBe('https://wolffiles.eu/clan/6')->title->toStartWith('B – ');
});

it('describes a forum post that is only a picture', function () use ($head) {
    DB::table('forum_categories')->insert(['id' => 1, 'name' => 'Mapping', 'slug' => 'mapping']);
    foreach (['bild' => '[img]https://example.com/a.jpg[/img]', 'zitat' => '[quote=Bob][img]https://example.com/b.jpg[/img][/quote]'] as $slug => $body) {
        $thread = ForumThread::create(['forum_category_id' => 1, 'user_id' => 1, 'title' => $slug, 'slug' => $slug, 'posts_count' => 1, 'last_post_at' => now()]);
        ForumPost::create(['forum_thread_id' => $thread->id, 'user_id' => 1, 'body' => $body]);
    }
    $page = $head($this, '/forum/mapping/bild');
    expect($page['schema']['DiscussionForumPosting'])->toHaveKey('image', 'https://example.com/a.jpg')->not->toHaveKey('text')->and($page['description'])->toContain('bild')->toContain('Mapping')
        ->and($head($this, '/forum/mapping/zitat')['schema'])->not->toHaveKey('DiscussionForumPosting');
});

it('has a description on the smaller pages in every language', function () use ($head) {
    DB::table('users')->update(['created_at' => now()]);
    DB::table('wiki_categories')->insert(['id' => 1, 'name' => 'Waffen', 'slug' => 'waffen', 'is_active' => 1]);
    WikiArticle::create(['title' => 'MP40', 'slug' => 'mp40', 'locale' => 'en', 'wikitext' => 'Text', 'user_id' => 1, 'status' => 'published', 'published_at' => now(), 'wiki_category_id' => 1]);
    DB::table('categories')->insert(['id' => 20, 'name' => 'Movies', 'slug' => 'movies', 'is_active' => 1]);
    expect(FileSeo::description(seoFile(['title' => 'Frags', 'category_id' => 20])))->toStartWith('Frags: movie from Wolfenstein: Enemy Territory.');
    foreach (['/achievements', '/wayback', '/contact', '/donate', '/testserver', '/tracker/scrims', '/clans/recruiting', '/user/1', '/wiki?category=waffen'] as $url) {
        expect($head($this, $url)['description'])->not->toBeNull($url)->not->toMatch('/^\w+\.\w+$/');
    }
    $keys = array_keys(require lang_path('en/seo.php'));
    foreach (Locales::site() as $locale) {
        expect(array_keys(require lang_path("{$locale}/seo.php")))->toBe($keys, $locale);
        foreach ([1, 2] as $n) {
            expect(trans_choice('seo.category_text', $n, ['name' => 'Maps', 'game' => 'ET'], $locale))->toContain((string) $n)->not->toContain('|')->not->toContain(':count');
        }
    }
    expect(trans_choice('seo.category_text', 1, ['name' => 'Maps', 'game' => 'ET'], 'en'))->toContain('1 file to');
});

it('keeps hidden categories and news from the future out of the index', function () use ($head) {
    seoFile();
    expect($head($this, '/categories/10')['robots'])->toBeNull();
    DB::table('categories')->where('id', 10)->update(['is_visible' => 0]);
    expect($head($this, '/categories/10')['robots'])->toBe('noindex,follow');

    $post = fn (string $slug, $at) => DB::table('posts')->insert(['title' => $slug, 'slug' => $slug, 'content' => 'Text', 'user_id' => 1, 'is_published' => 1, 'published_at' => $at, 'content_translations' => json_encode(['en' => 'Text'])]);
    $post('jetzt', now()->subDay());
    $post('bald', now()->addDay());
    expect($head($this, '/news/bald')['robots'])->toBe('noindex,follow');
    $german = $head($this, '/news/jetzt?lang=de');
    expect($german['robots'])->toBeNull()->and($german['canonical'])->toEndWith('/news/jetzt?lang=de')->and($german['schema']['NewsArticle']['url'])->toBe($german['canonical']);
});
