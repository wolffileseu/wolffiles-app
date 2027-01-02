<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\WikiArticle;
use App\Models\WikiArticleTranslation;
use App\Models\WikiCategory;
use App\Models\WikiImportRun;
use App\Models\WikiMedia;
use App\Models\WikiRedirect;
use App\Models\WikiRevision;
use App\Services\Wiki\WikiMediaService;
use App\Services\Wiki\WikitextParser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Liest <slug>.de.wiki und <slug>.en.wiki aus einem Ordner, dazu Bilder aus bilder/ darin oder daneben.
 * Löscht nie etwas; was auf der Website geändert wurde, fasst er nur mit --overwrite an.
 */
class WikiImport extends Command
{
    protected $signature = 'wiki:import {dir? : Ordner mit den .wiki-Dateien}
                            {--dry-run : Nur zeigen, was passieren würde}
                            {--user=1 : ID des Verfassers}
                            {--publish : Neue Artikel gleich veröffentlichen, sonst Entwurf}
                            {--overwrite : Auch Texte ersetzen, die nicht aus einem Import stammen}
                            {--undo= : Nummer eines Laufs, der zurückgenommen wird}';

    protected $description = 'Wiki-Artikel in mehreren Sprachen aus Dateien anlegen oder aktualisieren';

    /** Kategorie in den Dateien => [slug der Website, Namen, Einleitung]. game und mapping gab es schon unter anderem Namen. */
    private const CATEGORIES = [
        'game' => ['gameplay', ['de' => 'Spiel', 'en' => 'Game'], ['de' => 'Klassen, Waffen, Spielmodi und alles, was du zum Spielen wissen musst.', 'en' => 'Classes, weapons, game modes and everything you need to know to play.']],
        'maps' => ['maps', ['de' => 'Maps', 'en' => 'Maps'], ['de' => 'Maps mit ihren Zielen, Wegen und Besonderheiten.', 'en' => 'Maps with their objectives, routes and peculiarities.']],
        'mods' => ['mods', ['de' => 'Mods', 'en' => 'Mods'], ['de' => 'Was die Mods können und wie du sie einstellst.', 'en' => 'What the mods can do and how to set them up.']],
        'server' => ['server', ['de' => 'Server', 'en' => 'Servers'], ['de' => 'Einen eigenen Server aufsetzen, einstellen und betreuen.', 'en' => 'Setting up, configuring and looking after your own server.']],
        'bots' => ['bots', ['de' => 'Bots', 'en' => 'Bots'], ['de' => 'Bots einrichten, Wegpunkte bauen und Skripte schreiben.', 'en' => 'Setting up bots, building waypoints and writing scripts.']],
        'mapping' => ['et-mapping-tutorial', ['de' => 'Mapping', 'en' => 'Mapping'], ['de' => 'Eigene Maps bauen: vom ersten Brush bis zum fertigen PK3.', 'en' => 'Building your own maps: from the first brush to the finished PK3.']],
        'client' => ['client', ['de' => 'Client', 'en' => 'Client'], ['de' => 'Installieren, einstellen und Fehler beheben.', 'en' => 'Installing, configuring and fixing problems.']],
        'community' => ['community', ['de' => 'Community', 'en' => 'Community'], ['de' => 'Clans, Ereignisse und Geschichte der Community.', 'en' => 'Clans, events and the history of the community.']],
        'glossar' => ['glossar', ['de' => 'Glossar', 'en' => 'Glossary'], ['de' => 'Begriffe und Abkürzungen kurz erklärt.', 'en' => 'Terms and abbreviations in brief.']],
    ];

    /** Alter Name => neuer Name; die alte Adresse leitet danach weiter */
    private const RENAMED = ['hauptseite' => 'main-page'];

    /** Spalten, die ein Lauf ändert und --undo zurückschreibt */
    private const ARTICLE = ['slug', 'title', 'locale', 'content', 'wikitext', 'excerpt', 'wiki_category_id', 'status', 'tags', 'is_redirect', 'redirect_target', 'approved_by', 'published_at', 'updated_at', 'deleted_at'];

    private const TEXT = ['locale', 'title', 'excerpt', 'wikitext', 'content_html', 'updated_by', 'updated_at'];

    /** @var array<string, int> */
    private array $count = [];

    private array $snapshot = ['articles' => [], 'categories' => [], 'media' => []];

    public function handle(): int
    {
        [$this->count, $this->snapshot] = [[], ['articles' => [], 'categories' => [], 'media' => []]];
        if ($this->option('undo') !== null) {
            return $this->undo((int) $this->option('undo'));
        }
        $dir = rtrim((string) $this->argument('dir'), '/');
        if ($dir === '' || ! is_dir($dir)) {
            $this->error("Ordner nicht gefunden: {$dir}");

            return self::FAILURE;
        }
        if (! $user = User::find((int) $this->option('user'))) {
            $this->error('Diesen Nutzer gibt es nicht: '.$this->option('user'));

            return self::FAILURE;
        }
        $articles = $this->read($dir);
        $dry = (bool) $this->option('dry-run');
        $pictures = $this->pictures($dir, $user->id, $dry);

        DB::beginTransaction();
        try {
            WikiRevision::as($user->id, 'Import', function () use ($articles, $user) {
                foreach ($articles as $slug => $files) {
                    $this->import($slug, $files, $user->id);
                }
            });
            $this->checkLinks($articles, $pictures);
            $run = $dry || ! array_filter($this->snapshot) ? null : WikiImportRun::create(['user_id' => $user->id, 'dir' => $dir, 'snapshot' => $this->snapshot]);
            $dry ? DB::rollBack() : DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            $this->undoPictures($this->snapshot['media']);
            throw $e;
        }

        $this->newLine();
        $this->info(($dry ? 'Probelauf, nichts gespeichert. ' : '').collect($this->count)->map(fn ($n, $what) => "{$n} {$what}")->implode(', '));
        if ($run) {
            $this->info("Lauf {$run->id}. Zurücknehmen mit: wiki:import --undo={$run->id}");
        }

        return isset($this->count['Fehler']) ? self::FAILURE : self::SUCCESS;
    }

    private function note(string $what, string $line, string $level = 'line'): void
    {
        $this->count[$what] = ($this->count[$what] ?? 0) + 1;
        $this->$level(str_pad($what, 14).' '.$line);
    }

    // ------------------------------------------------------------ Dateien

    /** @return array<string, array<string, array{head: array<string, string>, text: string}>> slug => Sprache => Inhalt */
    private function read(string $dir): array
    {
        $articles = [];
        foreach (glob($dir.'/*.wiki') ?: [] as $path) {
            $name = basename($path);
            if (! preg_match('/^([a-z0-9]+(?:-[a-z0-9]+)*)\.('.implode('|', WikiArticle::LOCALES).')\.wiki$/', $name, $m)) {
                $this->note('Fehler', "{$name}: Name passt nicht zu <slug>.<sprache>.wiki", 'error');

                continue;
            }
            if (! preg_match('/\A(?:\xEF\xBB\xBF)?---\R(.*?)\R---[ \t]*\R(.*)\z/s', (string) file_get_contents($path), $parts) || ! mb_check_encoding($parts[2], 'UTF-8')) {
                $this->note('Fehler', "{$name}: Kopf zwischen --- fehlt oder kein UTF-8", 'error');

                continue;
            }
            $head = [];
            foreach (preg_split('/\R/', $parts[1]) as $line) {
                if (preg_match('/^([a-z]+):\s*(.*)$/', $line, $h)) {
                    $head[$h[1]] = trim($h[2]);
                }
            }
            $wrong = match (true) {
                blank($head['title'] ?? '') || mb_strlen($head['title']) > 255 => 'Titel fehlt oder ist zu lang',
                ! isset(self::CATEGORIES[$head['category'] ?? '']) => 'unbekannte Kategorie „'.($head['category'] ?? '').'“',
                trim($parts[2]) === '' => 'kein Text',
                default => null,
            };
            if ($wrong) {
                $this->note('Fehler', "{$name}: {$wrong}", 'error');

                continue;
            }
            $articles[$m[1]][$m[2]] = ['head' => $head, 'text' => trim(preg_replace('/\R/', "\n", $parts[2]))."\n"];
        }

        return $articles;
    }

    // ------------------------------------------------------------ Artikel

    private function import(string $slug, array $files, int $userId): void
    {
        foreach (array_diff(['de', 'en'], array_keys($files)) as $missing) {
            $this->note('Hinweis', "{$slug}: keine Datei für „{$missing}“", 'warn');
        }
        $find = fn ($name) => $name ? WikiArticle::withTrashed()->where('namespace', 'main')->where('slug', $name)->first() : null;
        $article = $find($slug) ?? $find(array_search($slug, self::RENAMED, true));
        $gone = (bool) $article?->trashed();
        $master = $article && ! $gone ? $article->locale : (isset($files['en']) ? 'en' : array_key_first($files));
        $head = $files[$master]['head'] ?? reset($files)['head'];
        $category = $this->category($head['category']);
        $tags = collect($files)->flatMap(fn ($f) => explode(',', $f['head']['tags'] ?? ''))->map(fn ($t) => trim($t))->filter()
            ->unique(fn ($t) => Str::lower($t))->values()->all();

        $texts = [];
        foreach ($files as $locale => $f) {
            $texts[$locale] = ['title' => $f['head']['title'], 'wikitext' => $f['text'],
                'excerpt' => filled($f['head']['excerpt'] ?? '') ? $f['head']['excerpt'] : WikitextParser::excerpt(WikitextParser::make(['locale' => $locale])->parse($f['text'])->html)];
        }

        if (! $article) {
            $article = new WikiArticle(['slug' => $slug, 'locale' => $master, 'user_id' => $userId, 'wiki_category_id' => $category->id, 'tags' => $tags, 'status' => 'draft']);
            $this->publish($article, $userId);
            $article->fill($texts[$master])->save();
            foreach (array_diff_key($texts, [$master => 1]) as $locale => $text) {
                $article->writeText($locale, $text);
            }
            $this->snapshot['articles'][] = ['id' => $article->id, 'before' => null, 'after' => $this->fingerprint($article->id)];
            $this->note('neu', "{$slug} [".implode(', ', array_keys($texts))."] {$article->title}");

            return;
        }

        $before = $this->state($article);
        $known = $article->translations()->get()->keyBy('locale');
        $mine = $this->importedHashes($article->id);
        $changed = $kept = [];
        foreach ($texts as $locale => $text) {
            $old = $known[$locale] ?? null;
            if ($old && $old->only(['title', 'wikitext', 'excerpt']) == $text) {
                continue;
            }
            // Von Hand geschrieben oder nach dem letzten Import geändert
            if ($old && ! $gone && ! $this->option('overwrite') && ! isset($mine[$locale][$this->hash($old)])) {
                $kept[] = $locale;

                continue;
            }
            $changed[$locale] = $text;
        }

        if ($gone) {
            $article->restore();
        }
        if ($article->slug !== $slug) {
            $article->update(['slug' => $slug]);
        }
        foreach ($changed as $locale => $text) {
            $article->writeText($locale, $text);
        }
        $article->setMainLanguage('en');
        if ($changed || ! $kept) {
            $article->fill(['wiki_category_id' => $category->id, 'tags' => $tags]);
            $this->publish($article, $userId);
            $article->isDirty() && $article->save();
        }
        if ($kept) {
            $this->note('übersprungen', "{$slug} [".implode(', ', $kept).'] auf der Website geändert oder dort geschrieben; ersetzen mit --overwrite', 'warn');
        }
        if ($this->fingerprint($article->id) === $before['hash']) {
            $kept || $this->note('unverändert', $slug);

            return;
        }
        $this->snapshot['articles'][] = ['id' => $article->id, 'before' => $before, 'after' => $this->fingerprint($article->id)];
        $this->note('aktualisiert', "{$slug} [".implode(', ', array_keys($changed) ?: ['Angaben'])."] {$article->title}");
    }

    private function publish(WikiArticle $article, int $userId): void
    {
        if ($this->option('publish') && $article->status !== 'published') {
            $article->fill(['status' => 'published', 'published_at' => $article->published_at ?? now(), 'approved_by' => $userId]);
        }
    }

    private function category(string $key): WikiCategory
    {
        [$slug, $names, $intro] = self::CATEGORIES[$key];
        $category = WikiCategory::where('slug', $slug)->first();
        if (! $category) {
            $category = WikiCategory::create(['slug' => $slug, 'name' => $names['en'], 'name_translations' => $names, 'description' => $intro['en'],
                'description_translations' => $intro, 'sort_order' => 10, 'is_active' => true]);
            $this->snapshot['categories'][] = ['id' => $category->id, 'before' => null];
            $this->note('Kategorie neu', "{$slug} ({$names['de']} / {$names['en']})");

            return $category;
        }
        // Nur leere Angaben ergänzen, was der Betreiber eingetragen hat bleibt
        $fill = array_filter([
            'name_translations' => blank($category->name_translations) ? $names : null,
            'description_translations' => blank($category->description_translations) ? $intro : null,
        ]);
        if ($fill) {
            $this->snapshot['categories'][] = ['id' => $category->id, 'before' => array_intersect_key($category->getRawOriginal(), $fill)];
            $category->update($fill);
            $this->note('Kategorie', "{$slug}: ".implode(', ', array_keys($fill)).' ergänzt');
        }

        return $category;
    }

    // ------------------------------------------------------------ Stand merken

    /** @return array{hash: string, article: array, texts: list<array>, categories: list<int>} */
    private function state(WikiArticle $article): array
    {
        $texts = DB::table('wiki_article_translations')->where('wiki_article_id', $article->id)->orderBy('locale')->get(self::TEXT);

        return [
            'hash' => $this->fingerprint($article->id),
            'article' => (array) DB::table('wiki_articles')->where('id', $article->id)->first(self::ARTICLE),
            'texts' => $texts->map(fn ($t) => (array) $t)->all(),
            'categories' => DB::table('wiki_article_category')->where('wiki_article_id', $article->id)->pluck('wiki_category_id')->all(),
        ];
    }

    /** Alles, was ein Mensch ändern kann; ohne Zähler, Zeiten und fertiges HTML. */
    private function fingerprint(int $id): string
    {
        // Leere Kurzbeschreibungen füllt sonst der nächste Besucher, und das sähe nach einer Änderung aus
        WikiArticleTranslation::where('wiki_article_id', $id)->whereNull('excerpt')->get()->each->summary();
        $article = (array) DB::table('wiki_articles')->where('id', $id)->first(['slug', 'title', 'locale', 'wikitext', 'wiki_category_id', 'status', 'tags', 'deleted_at']);
        $texts = DB::table('wiki_article_translations')->where('wiki_article_id', $id)->orderBy('locale')->get(['locale', 'title', 'wikitext', 'excerpt']);

        return sha1(json_encode([array_map(strval(...), $article), $texts]));
    }

    private function hash(WikiArticleTranslation $text): string
    {
        return sha1($text->title."\0".$text->wikitext);
    }

    /** Alles, was Importe je Sprache schon geschrieben haben. @return array<string, array<string, true>> */
    private function importedHashes(int $articleId): array
    {
        $hashes = [];
        WikiRevision::where('wiki_article_id', $articleId)->where('change_summary', 'Import')
            ->get(['locale', 'title', 'wikitext'])->each(function ($r) use (&$hashes) {
                $hashes[$r->locale][sha1($r->title."\0".$r->wikitext)] = true;
            });

        return $hashes;
    }

    // ------------------------------------------------------------ Bilder

    /** @return list<string> Dateinamen, die es danach im Wiki gibt */
    private function pictures(string $dir, int $userId, bool $dry): array
    {
        $folder = collect([$dir.'/bilder', dirname($dir).'/bilder'])->first(fn ($f) => is_dir($f));
        $disk = Storage::disk(WikiMediaService::DISK);
        $names = [];
        foreach ($folder ? glob($folder.'/*.*') : [] as $path) {
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            if (! in_array($ext, WikiMediaService::ALLOWED_EXT, true)) {
                continue;
            }
            // Fester Name: in den Artikeln steht [[File:name.png]]
            $name = Str::slug(pathinfo($path, PATHINFO_FILENAME)).'.'.$ext;
            $key = WikiMediaService::DIR.'/'.$name;
            $image = @getimagesize($path);
            $wrong = match (true) {
                ! $image => 'ist kein Bild',
                filesize($path) > WikiMediaService::MAX_BYTES => 'ist zu groß',
                in_array($name, $names, true) => "heißt im Wiki wie ein anderes ({$name})",
                default => null,
            };
            if ($wrong) {
                $this->note('Fehler', 'Bild '.basename($path).' '.$wrong, 'error');

                continue;
            }
            $hash = sha1_file($path);
            $media = WikiMedia::where('filename', $name)->first();
            if ($media?->hash === $hash) {
                $names[] = $name;

                continue;
            }
            if (($media && ! $media->hash) || (! $media && $disk->exists($key))) {
                $this->note('übersprungen', "Bild {$name}: im Wiki gibt es schon ein anderes mit diesem Namen", 'warn');
                $names[] = $name;

                continue;
            }
            $names[] = $name;
            $this->note($media ? 'Bild ersetzt' : 'Bild neu', $name);
            if ($dry) {
                continue;
            }
            $backup = null;
            if ($media) {
                $backup = WikiMediaService::DIR.'/alt/'.substr($media->hash, 0, 12).'-'.$name;
                $disk->exists($backup) || $disk->copy($key, $backup);
            }
            $this->upload($key, file_get_contents($path));
            $before = $media?->only(['mime_type', 'file_size', 'hash']);
            $media ??= new WikiMedia(['user_id' => $userId, 'path' => $key, 'filename' => $name, 'type' => 'image']);
            $media->fill(['mime_type' => $image['mime'], 'file_size' => filesize($path), 'hash' => $hash])->save();
            $this->snapshot['media'][] = ['id' => $media->id, 'path' => $key, 'backup' => $backup, 'before' => $before];
        }

        return $names;
    }

    private function upload(string $key, string $content): void
    {
        $disk = Storage::disk(WikiMediaService::DISK);
        if (! $disk->put($key, $content, 'public')) {
            throw new \RuntimeException("Hochladen fehlgeschlagen: {$key}");
        }
        // Wie in WikiMediaService: ohne eigenen Aufruf liefert das CDN sonst 403
        try {
            $disk->setVisibility($key, 'public');
        } catch (Throwable $e) {
            $this->warn("Sichtbarkeit von {$key}: {$e->getMessage()}");
        }
    }

    // ------------------------------------------------------------ Prüfen

    private function checkLinks(array $articles, array $pictures): void
    {
        $known = WikiArticle::where('namespace', 'main')->pluck('slug')->flip();
        $media = WikiMedia::pluck('filename')->merge($pictures)->flip();
        $missing = ['Link fehlt' => [], 'Bild fehlt' => []];
        foreach ($articles as $slug => $files) {
            foreach ($files as $locale => $f) {
                $parsed = WikitextParser::make(['locale' => $locale])->parse($f['text']);
                foreach (collect($parsed->links)->where('namespace', 'main')->pluck('slug')->unique() as $target) {
                    isset($known[$target]) || $missing['Link fehlt'][$target][] = "{$slug}.{$locale}";
                }
                foreach (collect($parsed->files)->pluck('path')->unique() as $target) {
                    isset($media[$target]) || $missing['Bild fehlt'][$target][] = "{$slug}.{$locale}";
                }
            }
        }
        foreach ($missing as $what => $targets) {
            ksort($targets);
            foreach ($targets as $target => $in) {
                $this->note($what, $target.' (in '.implode(', ', array_slice($in, 0, 4)).(count($in) > 4 ? ' und '.(count($in) - 4).' weiteren' : '').')', 'warn');
            }
        }
    }

    // ------------------------------------------------------------ Zurücknehmen

    private function undo(int $id): int
    {
        $run = WikiImportRun::find($id);
        if (! $run || $run->undone_at) {
            $this->error($run ? "Lauf {$id} ist schon zurückgenommen." : "Lauf {$id} gibt es nicht.");

            return self::FAILURE;
        }
        $left = 0;
        DB::transaction(function () use ($run, $id, &$left) {
            foreach (array_reverse($run->snapshot['articles']) as $entry) {
                $article = WikiArticle::withTrashed()->find($entry['id']);
                if (! $article) {
                    continue;
                }
                if ($this->fingerprint($article->id) !== $entry['after']) {
                    $left++;
                    $this->note('übersprungen', "{$article->slug}: seit dem Import geändert", 'warn');

                    continue;
                }
                $entry['before'] ? $this->putBack($article, $entry['before'], $run) : $article->delete();
                $this->note($entry['before'] ? 'zurückgesetzt' : 'Papierkorb', $article->slug);
            }
            foreach ($run->snapshot['categories'] as $entry) {
                $category = WikiCategory::find($entry['id']);
                if ($category && $entry['before'] !== null) {
                    DB::table('wiki_categories')->where('id', $category->id)->update($entry['before']);
                } elseif ($category && ! WikiArticle::inCategory($category->id)->exists()) {
                    $category->delete();
                }
            }
            $run->update(['undone_at' => now()]);
        });
        if ($left === 0) {
            $this->undoPictures($run->snapshot['media']);
        } elseif ($run->snapshot['media']) {
            $this->warn('Die Bilder bleiben, geänderte Artikel könnten sie zeigen.');
        }
        $this->info("Lauf {$id} zurückgenommen.");

        return self::SUCCESS;
    }

    private function putBack(WikiArticle $article, array $before, WikiImportRun $run): void
    {
        $texts = collect($before['texts'])->keyBy('locale');
        $now = $article->translations()->get()->keyBy('locale');
        foreach ($now as $locale => $text) {
            $old = $texts[$locale] ?? null;
            $old ? DB::table('wiki_article_translations')->where('id', $text->id)->update($old) : $text->delete();
        }
        DB::table('wiki_articles')->where('id', $article->id)->update($before['article']);
        WikiRedirect::where('namespace', 'main')->where('from_slug', $before['article']['slug'])->delete();
        $article->categoriesM2M()->sync($before['categories']);

        // Die Revisionen des Laufs bleiben, die Rücknahme kommt als neue dazu
        $article = WikiArticle::withTrashed()->find($article->id);
        foreach ($article->translations()->get() as $text) {
            if ($now[$text->locale]->wikitext !== $text->wikitext || $now[$text->locale]->title !== $text->title) {
                WikiRevision::as($run->user_id, null, fn () => WikiRevision::add($article, $text, "Import {$run->id} zurückgenommen"));
            }
        }
    }

    /** Nur Bilder, die seit dem Lauf niemand ersetzt hat. */
    private function undoPictures(array $entries): void
    {
        $disk = Storage::disk(WikiMediaService::DISK);
        foreach (array_reverse($entries) as $entry) {
            $media = WikiMedia::find($entry['id']);
            if ($entry['before']) {
                $this->upload($entry['path'], $disk->get($entry['backup']));
                $media?->update($entry['before']);
            } else {
                $disk->delete($entry['path']);
                $media?->delete();
            }
            $this->note('Bild zurück', $entry['path']);
        }
    }
}
