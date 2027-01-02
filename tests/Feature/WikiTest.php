<?php

use App\Filament\Resources\WikiArticleResource\Pages\EditWikiArticle;
use App\Filament\Resources\WikiArticleResource\Pages\ListWikiArticles;
use App\Http\Middleware\TrackUserActivity;
use App\Models\User;
use App\Models\WikiArticle;
use App\Models\WikiArticleTranslation;
use App\Models\WikiCategory;
use App\Models\WikiEdit;
use App\Models\WikiLink;
use App\Models\WikiMedia;
use App\Models\WikiRevision;
use App\Models\WikiTalkMessage;
use App\Services\SeoService;
use App\Services\Wiki\WikiHtml;
use App\Services\Wiki\WikitextParser;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

const WIKI_LANGUAGES = '2027_01_02_150000_add_languages_and_edits_to_wiki.php';

beforeEach(function () {
    foreach (glob(database_path('migrations/*.php')) as $file) {
        if (preg_match('/create_users|permission|wiki_and_tutorials|wiki_for_mediawiki|wiki_content|menus|wallpaper|badges_posts_settings|seasonal_events|pm_conversations_table|pm_conversation_participants|pm_messages_table|partner_links|create_site_stats|fastdl/', $file)) {
            try {
                (require $file)->up();
            } catch (RuntimeException) {
            }
        }
    }
    Schema::hasColumn('users', 'locale') || Schema::table('users', fn ($t) => $t->string('locale')->nullable());
    Schema::hasColumn('users', 'deleted_at') || Schema::table('users', fn ($t) => $t->softDeletes());
    Schema::hasTable('notifications') || Schema::create('notifications', fn ($t) => [$t->uuid('id'), $t->string('type')->nullable(), $t->morphs('notifiable'), $t->text('data')->nullable(), $t->timestamp('read_at')->nullable(), $t->timestamps()]);
    Schema::hasTable('menus') || Schema::create('menus', fn ($t) => [$t->id(), $t->string('location')]);
    (require database_path('migrations/'.WIKI_LANGUAGES))->up();

    Storage::fake('s3');
    $this->withoutVite()->withoutMiddleware(TrackUserActivity::class);
    DB::table('users')->insert([['id' => 1, 'name' => 'Anna', 'email' => 'a@example.com', 'password' => 'x'], ['id' => 2, 'name' => 'Bob', 'email' => 'b@example.com', 'password' => 'x']]);
    DB::table('roles')->insert(['id' => 1, 'name' => 'admin', 'guard_name' => 'web']);
    DB::table('model_has_roles')->insert(['role_id' => 1, 'model_type' => User::class, 'model_id' => 1]);
    [$this->anna, $this->bob] = [User::find(1), User::find(2)];
    $this->mods = WikiCategory::create(['name' => 'Mods', 'slug' => 'mods', 'name_translations' => ['de' => 'Mods', 'en' => 'Mods (en)']]);
});

function wikiArticle(array $with = []): WikiArticle
{
    return WikiArticle::create($with + ['title' => 'Oase', 'slug' => 'oasis', 'locale' => 'de', 'wikitext' => 'Deutscher Text.', 'user_id' => 1,
        'wiki_category_id' => WikiCategory::value('id'), 'status' => 'published', 'published_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
}

/** Alle Attribute mit on… oder javascript: und alle <script> im HTML, wie ein Browser es liest. */
function wikiScripts(string $html): array
{
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8"?><body>'.$html);
    $bad = [];
    foreach ((new DOMXPath($dom))->query('//body//*') as $el) {
        in_array($el->nodeName, ['script', 'iframe', 'object'], true) && $bad[] = $el->nodeName;
        foreach ($el->attributes as $a) {
            (str_starts_with($a->name, 'on') || preg_match('/^\s*javascript:/i', $a->value)) && $bad[] = $a->name;
        }
    }

    return $bad;
}

it('shows each visitor the text in his language, with fallback, note and switch', function () {
    wikiArticle()->writeText('en', ['title' => 'Oasis', 'wikitext' => 'English text.']);

    $this->get('/wiki/oasis?lang=de')->assertOk()->assertSee('Deutscher Text.')->assertDontSee('English text.')
        ->assertSee('hreflang="en"', false)->assertSee('hreflang="x-default"', false)
        ->assertSee('<link rel="canonical" href="'.e(route('wiki.show', ['slug' => 'oasis', 'lang' => 'de'])).'">', false)
        ->assertDontSee('Du liest die Fassung');
    $this->get('/wiki/oasis?lang=en')->assertSee('English text.')->assertSee('<h1 class="wiki-firstheading" lang="en">Oasis</h1>', false);
    // Nicht übersetzt: Englisch mit Hinweis
    $this->get('/wiki/oasis?lang=fi')->assertSee('English text.')->assertSee(__('wiki.not_translated', ['language' => WikiArticleTranslation::languageName('fi', 'fi'), 'shown' => WikiArticleTranslation::languageName('en', 'fi')], 'fi'));
});

it('falls back to German and then to any language', function () {
    $a = wikiArticle();
    expect($a->textFor('en')->locale)->toBe('de');
    $b = wikiArticle(['slug' => 'b', 'locale' => 'fr', 'title' => 'Bonjour']);
    expect($b->textFor('en')->locale)->toBe('fr');
});

it('writes labels in the language of the text', function () {
    $text = "__TOC__\n== A ==\n{{Warnung|x}}";
    expect(WikitextParser::make(['locale' => 'en'])->parse($text)->html)->toContain('>Contents<', 'aria-label="Warning"')
        ->and(WikitextParser::make(['locale' => 'de'])->parse($text)->html)->toContain('>Inhaltsverzeichnis<', 'aria-label="Warnung"');
});

it('searches and lists in every language', function () {
    wikiArticle()->writeText('en', ['title' => 'Oasis', 'wikitext' => 'The fountain']);
    wikiArticle(['slug' => 'x', 'title' => 'Anderes', 'wikitext' => 'Nichts davon', 'status' => 'draft']);

    $this->get('/wiki?q=fountain&lang=de')->assertOk()->assertSee('Oase');
    $this->get('/wiki?search=fountain&lang=en')->assertSee('Oasis');
    foreach (['/wiki?category=mods', '/wiki/special/all', '/wiki/special/recent', '/wiki/special/categories'] as $url) {
        $this->get($url.(str_contains($url, '?') ? '&' : '?').'lang=en')->assertOk()->assertSee('Oasis')->assertSee('Mods (en)')->assertDontSee('Anderes');
        $this->get($url.(str_contains($url, '?') ? '&' : '?').'lang=de')->assertSee('Oase');
    }
    $this->get('/wiki?category=gibt-es-nicht')->assertNotFound();
    $this->get('/wiki/special/random')->assertRedirect(route('wiki.show', 'oasis'));
});

it('marks missing pages until they exist, without touching the linking page', function () {
    wikiArticle(['wikitext' => 'Siehe [[fastdl|FastDL]].']);
    $this->get('/wiki/oasis?lang=de')->assertSee('wikilink-new', false)->assertSee('Diese Seite gibt es noch nicht');
    $this->get('/wiki/fastdl')->assertNotFound()->assertSee('fastdl');

    $new = wikiArticle(['slug' => 'fastdl', 'title' => 'FastDL', 'wikitext' => 'Neu.']);
    $this->get('/wiki/oasis')->assertDontSee('wikilink-new', false);
    expect(WikiLink::where('to_slug', 'fastdl')->value('to_article_id'))->toBe($new->id);
    $this->get('/wiki/special/links-to/fastdl?lang=de')->assertSee('Oase');
});

it('never lets wikitext become script code', function (string $evil) {
    foreach ([$evil, "{{Info|{$evil}}}", "{| class=\"wikitable\"\n|-\n| {$evil}\n|}", "== {$evil} ==\n__TOC__", "* {$evil}", "x<ref>{$evil}</ref>", "| a |\n| --- |\n| {$evil} |"] as $text) {
        expect(wikiScripts(WikiHtml::present(WikitextParser::make()->parse($text)->html, 'de')))->toBe([], $text);
    }
})->with([
    '<script>alert(1)</script>',
    '<img src=x onerror=alert(1)>',
    '[[File:x.png|a http://e/onerror=alert(1)//z]]',
    '[[a http://e/onmouseover=alert(1)//|x]]',
    '[http://e/"onclick=alert(1) x]',
    '[javascript:alert(1) x]',
    '[[File:x" onerror="alert(1).png|thumb|y" onload="alert(1)]]',
    "[[File:x.png|<nowiki>\" onerror=alert(1) x=\"</nowiki>]]",
    "\x01CODE_1\x01 <nowiki><script>alert(1)</script></nowiki>",
]);

it('keeps only harmless table attributes', function () {
    $html = WikitextParser::make()->parse("{| class=\"fixed inset-0 sortable\" id=\"top\" style=\"position:fixed;width:50%;background:url(http://e)\"\n|-\n| a\n|}")->html;
    expect($html)->toContain('<table class="wikitable sortable" style="width:50%">')->toContain('wiki-tablewrap');
});

it('keeps links with a text together in Markdown tables', function () {
    expect(WikitextParser::make()->parse("| a | b |\n| --- | --- |\n| x | [[tracker|Live]] |")->html)
        ->toContain('<td>x</td><td><a href="/wiki/tracker" class="wikilink">Live</a></td></tr>');
});

it('treats what visitors send as wikitext everywhere', function () {
    $this->actingAs($this->bob)->post('/wiki', ['title' => '<b>T</b>', 'content' => '<script>alert(1)</script> Text', 'wiki_category_id' => $this->mods->id])->assertRedirect();
    $article = WikiArticle::latest('id')->first();
    expect($article->status)->toBe('pending')->and($article->wikitext)->toContain('<script>')
        ->and(wikiScripts($article->content))->toBe([])->and(wikiScripts($article->translations->first()->content_html))->toBe([])
        ->and(wikiScripts(WikiRevision::first()->content))->toBe([]);

    $talk = wikiArticle();
    $this->post('/wiki/oasis/talk', ['title' => 'Frage', 'wikitext' => '[[a http://e/onmouseover=alert(1)//|x]]'])->assertRedirect();
    $this->post('/wiki/oasis/talk/1/reply', ['wikitext' => "'''Antwort'''"])->assertRedirect(route('wiki.talk', 'oasis').'#thread-1');
    // Früher gespeichertes HTML wird nicht mehr ausgegeben
    WikiTalkMessage::query()->update(['content_html' => '<script>alert(1)</script>']);
    $this->get('/wiki/oasis/talk')->assertOk()->assertDontSee('<script>alert(1)', false)->assertSee('<strong>Antwort</strong>', false);
});

it('hides unpublished articles and their history', function () {
    $draft = wikiArticle(['status' => 'draft']);
    foreach (['', '/history', '/talk', '/diff/1/1'] as $page) {
        $this->get('/wiki/oasis'.$page)->assertNotFound();
    }
    $this->actingAs($this->bob)->get("/wiki/{$draft->id}/edit")->assertNotFound();
    $this->actingAs($this->anna)->get('/wiki/oasis/history')->assertOk();
});

it('keeps the approved text online while a change waits', function () {
    $article = wikiArticle();
    $send = fn (string $text) => $this->actingAs($this->bob)->put("/wiki/{$article->id}", ['title' => 'Oase neu', 'content' => $text, 'locale' => 'de', 'wiki_category_id' => $this->mods->id, 'change_summary' => 'Besser'])->assertRedirect();
    $send('Erster Versuch.');
    $send('Neuer Text.');

    expect(WikiEdit::count())->toBe(1)->and(WikiArticle::waiting()->count())->toBe(1);
    $this->get('/wiki/oasis?lang=de')->assertSee('Deutscher Text.')->assertDontSee('Neuer Text.');
    $this->get("/wiki/{$article->id}/edit")->assertOk()->assertSee('Neuer Text.');

    WikiEdit::first()->approve(1);
    $this->get('/wiki/oasis')->assertSee('Neuer Text.')->assertSee('Oase neu');
    $last = $article->revisions()->first();
    expect(WikiArticle::waiting()->count())->toBe(0)->and($last->user_id)->toBe(2)->and($last->change_summary)->toBe('Besser');
});

it('lets the team check a change and edit every language in the panel', function () {
    Gate::before(fn () => true);
    Filament::setCurrentPanel('admin');
    $article = wikiArticle();
    $article->writeText('en', ['title' => 'Oasis', 'wikitext' => 'English text.']);
    $edit = fn (string $text) => WikiEdit::create(['wiki_article_id' => $article->id, 'user_id' => 2, 'locale' => 'en', 'title' => '<img src=x onerror=alert(1)>', 'wikitext' => $text]);
    $edit('<script>alert(1)</script>');

    $this->actingAs($this->anna);
    $list = Livewire::test(ListWikiArticles::class)->assertOk()->assertCanSeeTableRecords([$article])->mountTableAction('changes', $article);
    expect($list->html())->not->toContain('<script>alert(1)', '<img src=x');
    $list->setTableActionData(['edit' => 1, 'decision' => 'reject'])->callMountedTableAction()->assertHasNoTableActionErrors();
    expect(WikiEdit::first()->status)->toBe('rejected')->and($article->fresh()->textFor('en')->wikitext)->toBe('English text.');

    $edit('Better.');
    Livewire::test(ListWikiArticles::class)->callTableAction('changes', $article, ['edit' => 2, 'decision' => 'approve'])->assertHasNoTableActionErrors();
    expect($article->fresh()->textFor('en')->wikitext)->toBe('Better.');

    Livewire::test(EditWikiArticle::class, ['record' => 'oasis'])->assertOk()->assertSee('English')
        ->fillForm(['title' => 'Oase 2'])->call('save')->assertHasNoFormErrors();
    expect($article->fresh()->title)->toBe('Oase 2')->and($article->fresh()->textFor('de')->title)->toBe('Oase 2')
        ->and($article->fresh()->textFor('en')->wikitext)->toBe('Better.');
});

it('compares and restores revisions of each language', function () {
    $article = wikiArticle();
    $article->writeText('en', ['title' => 'Oasis', 'wikitext' => 'One']);
    $article->writeText('en', ['title' => 'Oasis', 'wikitext' => 'Two']);
    expect($article->revisions()->pluck('wikitext', 'revision_number')->all())->toBe([3 => 'Two', 2 => 'One', 1 => 'Deutscher Text.']);

    $this->actingAs($this->anna)->get('/wiki/oasis/diff/2/3')->assertOk()->assertSee('One')->assertSee('Two');
    $this->post('/wiki/oasis/restore/2')->assertRedirect();
    expect($article->fresh()->textFor('en')->wikitext)->toBe('One')->and($article->fresh()->wikitext)->toBe('Deutscher Text.');
});

it('does not count reading as an edit', function () {
    $article = wikiArticle();
    DB::table('wiki_articles')->update(['updated_at' => '2026-01-01 00:00:00']);
    $this->get('/wiki/oasis')->assertOk();
    expect($article->fresh()->view_count)->toBe(1)->and($article->fresh()->updated_at->year)->toBe(2026);
});

it('finds the language of the old articles', function () {
    (require database_path('migrations/'.WIKI_LANGUAGES))->down();
    $old = fn (int $id, string $text) => [
        DB::table('wiki_articles')->insert(['id' => $id, 'title' => "T{$id}", 'slug' => "t{$id}", 'content' => 'x', 'wikitext' => $text, 'user_id' => 1, 'status' => 'published', 'published_at' => now(), 'created_at' => now(), 'updated_at' => now()]),
        DB::table('wiki_article_translations')->insert(['wiki_article_id' => $id, 'locale' => 'de', 'title' => "T{$id}", 'wikitext' => $text, 'content_html' => '<p>alt</p>']),
    ];
    $old(1, 'This is the guide and you are reading it with the team.');
    $old(2, 'Das ist die Anleitung und du liest sie mit dem Team.');
    DB::table('wiki_articles')->insert(['id' => 3, 'title' => 'T3', 'slug' => 't3', 'content' => '<script>alert(1)</script>', 'user_id' => 2, 'status' => 'published', 'published_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    (require database_path('migrations/'.WIKI_LANGUAGES))->up();

    expect(WikiArticle::pluck('locale', 'id')->all())->toBe([1 => 'en', 2 => 'de', 3 => 'de'])
        ->and(WikiArticleTranslation::orderBy('wiki_article_id')->pluck('locale', 'wiki_article_id')->all())->toBe([1 => 'en', 2 => 'de', 3 => 'de']);
    $this->get('/wiki/t1')->assertSee('This is the guide')->assertDontSee('<p>alt</p>', false);
    $this->get('/wiki/t3')->assertDontSee('<script>alert(1)', false);
});

it('lists every language in the sitemap', function () {
    createFileTables();
    Schema::table('categories', fn ($t) => $t->timestamps());
    wikiArticle()->writeText('en', ['title' => 'Oasis', 'wikitext' => 'English']);
    wikiArticle(['slug' => 'nur-deutsch']);
    wikiArticle(['slug' => 'entwurf', 'status' => 'draft']);

    $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
    expect(simplexml_load_string($xml))->not->toBeFalse()
        ->and($xml)->toContain('/wiki/oasis?lang=de</loc>', '/wiki/oasis?lang=en</loc>', 'hreflang="en"', '/wiki/nur-deutsch</loc>')->not->toContain('entwurf')
        ->and(array_column(SeoService::getSitemapUrls(), 'url'))->toContain(route('wiki.special.categories'));
});

// ------------------------------------------------------------ Import

function wikiFiles(array $files): string
{
    $dir = sys_get_temp_dir().'/wiki-import-'.getmypid().'-'.bin2hex(random_bytes(4)).'/artikel';
    mkdir($dir.'/bilder', 0777, true);
    foreach ($files as $name => [$title, $text]) {
        file_put_contents("{$dir}/{$name}.wiki", "---\ntitle: {$title}\ncategory: bots\ntags: omnibot, ".substr($name, -2)."\nexcerpt: Kurz {$title}\ngame: et\npictures: GEHEIM | x\nsources: GEHEIM\n---\n{$text}\n");
    }

    return $dir;
}

it('imports both languages, pictures and categories, and nothing twice', function () {
    $dir = wikiFiles(['omni-bot.de' => ['Omni-Bot', "Deutsch [[oasis|Oase]]\n\n[[File:bild.png|thumb|Bild]]"], 'omni-bot.en' => ['Omni-Bot EN', 'English']]);
    imagepng(imagecreatetruecolor(4, 4), $dir.'/bilder/Bild.png');

    $this->artisan('wiki:import', ['dir' => $dir, '--dry-run' => true])->assertSuccessful();
    expect(WikiArticle::count())->toBe(0)->and(WikiCategory::count())->toBe(1);
    Storage::disk('s3')->assertMissing('wiki/bild.png');

    $this->artisan('wiki:import', ['dir' => $dir, '--publish' => true])->assertSuccessful();
    $article = WikiArticle::where('slug', 'omni-bot')->first();
    expect($article->status)->toBe('published')->and($article->tags)->toBe(['omnibot', 'de', 'en'])
        ->and($article->category->name_translations)->toHaveKeys(['de', 'en'])
        ->and($article->localizedTitle('en'))->toBe('Omni-Bot EN')->and($article->localizedExcerpt('de'))->toBe('Kurz Omni-Bot')
        ->and(WikiMedia::value('filename'))->toBe('bild.png')
        ->and(json_encode([$article, $article->translations, WikiRevision::all()]))->not->toContain('GEHEIM');
    Storage::disk('s3')->assertExists('wiki/bild.png');

    $revisions = WikiRevision::count();
    $this->artisan('wiki:import', ['dir' => $dir, '--publish' => true])->expectsOutputToContain('1 unverändert')->assertSuccessful();
    expect(WikiRevision::count())->toBe($revisions)->and(DB::table('wiki_import_runs')->count())->toBe(1);
});

it('leaves texts from the website alone unless told otherwise, and undoes a run', function () {
    $article = wikiArticle();
    $dir = wikiFiles(['oasis.de' => ['Oase Import', 'Importiert.'], 'neu.de' => ['Neu', 'Neu.']]);

    $this->artisan('wiki:import', ['dir' => $dir])->assertSuccessful();
    expect($article->fresh()->wikitext)->toBe('Deutscher Text.')->and(WikiArticle::where('slug', 'neu')->value('status'))->toBe('draft');

    WikiArticleTranslation::where('wiki_article_id', $article->id)->toBase()->update(['excerpt' => null]);
    $this->artisan('wiki:import', ['dir' => $dir, '--overwrite' => true])->assertSuccessful();
    $this->get('/wiki/oasis')->assertOk();
    $this->get('/wiki')->assertOk();
    expect($article->fresh()->wikitext)->toBe("Importiert.\n")
        ->and(WikiRevision::where('wiki_article_id', $article->id)->pluck('wikitext'))->toContain('Deutscher Text.');

    $this->artisan('wiki:import', ['--undo' => 2])->assertSuccessful();
    $back = $article->fresh();
    expect($back->only(['title', 'wikitext', 'wiki_category_id', 'status']))->toBe(['title' => 'Oase', 'wikitext' => 'Deutscher Text.', 'wiki_category_id' => $this->mods->id, 'status' => 'published'])
        ->and($back->textFor('de')->wikitext)->toBe('Deutscher Text.');

    $this->artisan('wiki:import', ['--undo' => 1])->assertSuccessful();
    expect(WikiArticle::where('slug', 'neu')->exists())->toBeFalse()->and(WikiCategory::where('slug', 'bots')->exists())->toBeFalse();
    $this->artisan('wiki:import', ['--undo' => 1])->assertFailed();

    // Aus dem Papierkorb wieder da
    $this->artisan('wiki:import', ['dir' => $dir])->assertSuccessful();
    expect(WikiArticle::where('slug', 'neu')->exists())->toBeTrue();
});

it('does not undo what people changed since, and reports broken files', function () {
    $dir = wikiFiles(['neu.de' => ['Neu', 'Neu.']]);
    $this->artisan('wiki:import', ['dir' => $dir])->assertSuccessful();
    WikiArticle::first()->writeText('de', ['title' => 'Neu', 'wikitext' => 'Von Hand.']);
    $this->artisan('wiki:import', ['--undo' => 1])->expectsOutputToContain('seit dem Import geändert');
    expect(WikiArticle::first()->wikitext)->toBe('Von Hand.');

    file_put_contents($dir.'/kaputt.de.wiki', 'ohne Kopf');
    $this->artisan('wiki:import', ['dir' => $dir])->assertFailed();
});

// ------------------------------------------------------------ Englisch ist die Hauptsprache

it('makes the English text the main one, keeps the German and redirects the old main page', function () {
    $home = wikiArticle(['slug' => 'hauptseite', 'title' => 'Hauptseite', 'wikitext' => 'Alter Text.']);
    wikiArticle(['slug' => 'links', 'locale' => 'en', 'wikitext' => '[[Hauptseite]]']);
    $dir = wikiFiles(['main-page.de' => ['Hauptseite', 'Willkommen.'], 'main-page.en' => ['Main page', 'Welcome.'], 'neu.de' => ['Neu', 'Neu.'], 'neu.en' => ['New', 'New.']]);
    $this->artisan('wiki:import', ['dir' => $dir, '--publish' => true, '--overwrite' => true])->assertSuccessful();

    expect($home->fresh()->only(['slug', 'locale', 'title', 'wikitext']))->toBe(['slug' => 'main-page', 'locale' => 'en', 'title' => 'Main page', 'wikitext' => "Welcome.\n"])
        ->and($home->fresh()->textFor('de')->wikitext)->toBe("Willkommen.\n")
        ->and(WikiArticle::firstWhere('slug', 'neu')->only(['locale', 'title']))->toBe(['locale' => 'en', 'title' => 'New'])
        ->and(WikiRevision::where('wiki_article_id', $home->id)->pluck('wikitext'))->toContain('Alter Text.');
    $this->get('/wiki/hauptseite')->assertStatus(301)->assertRedirect('/wiki/main-page');
    $this->get('/wiki')->assertRedirect('/wiki/main-page');
    $this->get('/wiki/links')->assertOk()->assertDontSee('wikilink-new');

    $this->artisan('wiki:import', ['dir' => $dir, '--publish' => true])->expectsOutputToContain('2 unverändert')->assertSuccessful();
    $this->artisan('wiki:import', ['--undo' => 1])->assertSuccessful();
    expect($home->fresh()->only(['slug', 'locale', 'title', 'wikitext']))->toBe(['slug' => 'hauptseite', 'locale' => 'de', 'title' => 'Hauptseite', 'wikitext' => 'Alter Text.'])
        ->and($home->translations()->pluck('locale')->all())->toBe(['de']);
    $this->get('/wiki/hauptseite')->assertOk();
});

it('adds English to a German article and makes it the main text', function () {
    $article = wikiArticle(['slug' => 'nur-deutsch']);
    $dir = wikiFiles(['nur-deutsch.en' => ['Only German', 'Now in English.']]);
    $this->artisan('wiki:import', ['dir' => $dir])->assertSuccessful();

    expect($article->fresh()->locale)->toBe('en')->and($article->fresh()->textFor('de')->wikitext)->toBe('Deutscher Text.')
        ->and($article->fresh()->textFor('fr')->wikitext)->toBe("Now in English.\n");
});

it('turns old articles with an English translation into English main texts', function () {
    (require database_path('migrations/'.WIKI_LANGUAGES))->down();
    DB::table('wiki_articles')->insert(['id' => 9, 'title' => 'Seite', 'slug' => 'seite', 'content' => '<p>de</p>', 'wikitext' => 'Das ist der deutsche Text und die Seite.', 'user_id' => 1, 'status' => 'published', 'published_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    foreach (['de' => 'Das ist der deutsche Text und die Seite.', 'en' => 'This is the page.'] as $l => $text) {
        DB::table('wiki_article_translations')->insert(['wiki_article_id' => 9, 'locale' => $l, 'title' => "T {$l}", 'wikitext' => $text, 'content_html' => "<p>{$l}</p>"]);
    }
    (require database_path('migrations/'.WIKI_LANGUAGES))->up();

    expect(WikiArticle::find(9)->only(['locale', 'title', 'wikitext']))->toBe(['locale' => 'en', 'title' => 'T en', 'wikitext' => 'This is the page.'])
        ->and(WikiArticle::find(9)->textFor('de')->wikitext)->toContain('deutsche Text');
});

it('puts the edit link behind the heading', function () {
    $article = wikiArticle(['wikitext' => "== Eins ==\nText\n\n=== [[oasis|Zwei]] ===\nText"]);
    $html = WikiHtml::present($article->textFor('de')->html(), 'de', $article);
    expect($html)->toMatch('~Eins(?:</span>)?\s*<span class="wiki-editsection">.*?</span></h2>~s')->toMatch('~Zwei</a>(?:</span>)?\s*<span class="wiki-editsection">.*?data-section="2".*?</span></h3>~s');
});
