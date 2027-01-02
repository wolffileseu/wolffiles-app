<?php

namespace App\Support;

use App\Filament\AdminNavigation;
use App\Filament\Resources;
use App\Models\HandbookRevision;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Handbuch für Moderatoren. Die Originale liegen als Markdown in resources/handbook/{de,fr,en},
 * Änderungen aus dem Admin-Bereich in handbook_revisions. Ein geändertes Kapitel wird nie überschrieben.
 */
class Handbook
{
    public const LOCALES = ['de' => 'Deutsch', 'fr' => 'Français', 'en' => 'English'];

    public const MAX_LENGTH = 100000;

    /** Bereiche der Rechte-Tabelle: Resource => Name in den Rechten */
    private const AREAS = [
        Resources\FileResource::class => 'file',
        Resources\LuaScriptResource::class => 'lua::script',
        Resources\DemoResource::class => 'demo',
        Resources\TrackerClaimResource::class => 'tracker::claim',
        Resources\PostResource::class => 'post',
        Resources\ReportResource::class => 'report',
        Resources\PmMessageReportResource::class => 'pm::message::report',
        Resources\CommentResource::class => 'comment',
        Resources\WikiArticleResource::class => 'wiki::article',
        Resources\CategoryResource::class => 'category',
        Resources\TagResource::class => 'tag',
        Resources\UserResource::class => 'user',
    ];

    public static function canEdit(?User $user): bool
    {
        return (bool) $user?->isModerator();
    }

    /** Gewählte Admin-Sprache, sonst die des Kontos; alles außer de/fr/en liest Englisch. */
    public static function localeFor(?User $user, mixed $chosen = null): string
    {
        foreach ([$chosen, $user?->locale] as $locale) {
            if (is_string($locale) && $locale !== '') {
                return isset(self::LOCALES[$locale]) ? $locale : 'en';
            }
        }

        return 'en';
    }

    // ------------------------------------------------------------ Kapitel

    /** @return array<string, string> Kennung => Dateiname, in der Reihenfolge der Dateinamen (01-…, 02-…) */
    public static function chapters(): array
    {
        static $chapters = null;

        return $chapters ??= collect(glob(resource_path('handbook/en/*.md')) ?: [])
            ->mapWithKeys(fn ($path) => [preg_replace('/^\d+-/', '', basename($path, '.md')) => basename($path)])->all();
    }

    public static function original(string $chapter, string $locale): string
    {
        $file = self::chapters()[$chapter] ?? null;
        $path = resource_path("handbook/{$locale}/{$file}");

        return $file && isset(self::LOCALES[$locale]) && is_file($path) ? self::clean((string) file_get_contents($path)) : '';
    }

    public static function latest(string $chapter, string $locale): ?HandbookRevision
    {
        return HandbookRevision::where(compact('chapter', 'locale'))->latest('id')->first();
    }

    public static function text(string $chapter, string $locale): string
    {
        $latest = self::latest($chapter, $locale);

        return $latest?->kind === 'edit' ? $latest->body : self::original($chapter, $locale);
    }

    /** @return array<string, string> Alle Kapitel einer Sprache mit einer einzigen Abfrage */
    public static function texts(string $locale): array
    {
        $edits = HandbookRevision::whereIn('id', HandbookRevision::where('locale', $locale)->groupBy('chapter')->selectRaw('MAX(id)'))
            ->where('kind', 'edit')->pluck('body', 'chapter');

        return collect(self::chapters())->map(fn ($file, $chapter) => $edits[$chapter] ?? self::original($chapter, $locale))->all();
    }

    public static function title(string $text, string $chapter = ''): string
    {
        return preg_match('/^#\s+(.+)$/m', $text, $m) ? trim($m[1]) : Str::headline($chapter);
    }

    /** Hat sich das Original geändert, seit dieser Text bearbeitet wurde? */
    public static function outdated(?HandbookRevision $latest): bool
    {
        return $latest?->kind === 'edit' && $latest->base_hash !== sha1(self::original($latest->chapter, $latest->locale));
    }

    // ------------------------------------------------------------ Ändern

    /**
     * @param ?int $seen Stand, den der Bearbeiter geöffnet hatte
     * @return 'saved'|'unchanged'|'conflict'
     */
    public static function save(string $chapter, string $locale, string $body, ?int $user, ?int $seen): string
    {
        $original = self::original($chapter, $locale);
        $body = self::clean($body);

        return DB::transaction(function () use ($chapter, $locale, $body, $user, $seen, $original) {
            $latest = HandbookRevision::where(compact('chapter', 'locale'))->latest('id')->lockForUpdate()->first();
            if ($latest?->id !== $seen) {
                return 'conflict';
            }
            $shown = $latest?->kind === 'edit' ? $latest->body : $original;
            if ($body === $shown) {
                return 'unchanged';
            }
            $row = ['chapter' => $chapter, 'locale' => $locale, 'user_id' => $user];
            // Vor der ersten Änderung das Original festhalten, damit der alte Text im Verlauf steht
            if ($latest?->kind !== 'edit' && $latest?->body !== $original) {
                HandbookRevision::create(['kind' => 'original', 'body' => $original, 'base_hash' => sha1($original), 'user_id' => null] + $row);
            }
            HandbookRevision::create(['kind' => $body === $original ? 'reset' : 'edit', 'body' => $body,
                'base_hash' => $latest?->kind === 'edit' ? $latest->base_hash : sha1($original)] + $row);

            return 'saved';
        });
    }

    public static function restore(HandbookRevision $old, ?int $user): string
    {
        return self::save($old->chapter, $old->locale, $old->body, $user, self::latest($old->chapter, $old->locale)?->id);
    }

    public static function reset(string $chapter, string $locale, ?int $user): string
    {
        return self::save($chapter, $locale, self::original($chapter, $locale), $user, self::latest($chapter, $locale)?->id);
    }

    /** Hinweis „Original hat sich geändert“ ist erledigt. */
    public static function acceptOriginal(string $chapter, string $locale): void
    {
        $latest = self::latest($chapter, $locale);
        $latest?->kind === 'edit' && $latest->update(['base_hash' => sha1(self::original($chapter, $locale))]);
    }

    private static function clean(string $text): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", $text))."\n";
    }

    // ------------------------------------------------------------ Platzhalter, die die Website ausfüllt

    /** [[rights]] = Rechte der Rolle moderator, [[reasons:de]] = fertige Ablehnungsgründe in einer Sprache */
    public static function expand(string $text, string $locale): string
    {
        $text = preg_replace_callback('/^\[\[reasons:(de|fr|en)\]\]$/m', fn ($m) => self::reasons($m[1]), $text);

        return preg_replace_callback('/^\[\[rights\]\]$/m', fn () => self::rights($locale), $text);
    }

    private static function reasons(string $locale): string
    {
        return collect(FileReview::REASONS)->map(fn ($r) => '**'.__("review.reason.{$r}.label", locale: $locale)."**\n\n```text\n".__("review.reason.{$r}.text", locale: $locale)."\n```")->implode("\n\n");
    }

    private static function rights(string $locale): string
    {
        $role = Role::with('permissions')->where('name', 'moderator')->first();
        if (! $role) {
            return __('handbook.rights_none', locale: $locale);
        }
        $has = $role->permissions->pluck('name')->flip();
        $t = fn (string $key) => __("handbook.rights_{$key}", locale: $locale);
        $rows = collect(['| '.$t('area').' | '.$t('view').' | '.$t('create').' | '.$t('update').' | '.$t('delete').' |', '|---|---|---|---|---|']);

        $before = app()->getLocale();
        app()->setLocale($locale);
        try {
            foreach (self::AREAS as $resource => $subject) {
                $cells = array_map(fn ($right) => $has->has("{$right}_{$subject}"), ['view_any', 'create', 'update', 'delete']);
                if (array_filter($cells)) {
                    $name = AdminTrans::t((string) (AdminNavigation::labelFor($resource) ?? $resource::getNavigationLabel()));
                    $rows->push('| '.$name.' | '.implode(' | ', array_map(fn ($c) => $c ? '**'.$t('yes').'**' : $t('no'), $cells)).' |');
                }
            }
        } finally {
            app()->setLocale($before);
        }

        return $rows->implode("\n");
    }

    // ------------------------------------------------------------ Anzeige

    public static function render(string $text, string $locale): HandbookText
    {
        return HandbookText::from(self::expand($text, $locale), $locale);
    }

    /**
     * Sucht in allen Kapiteln, ohne Groß/Klein und Akzente; alle Wörter müssen im selben Abschnitt stehen.
     *
     * @return Collection<int, array{chapter: string, title: string, heading: string, anchor: string, snippet: string}>
     */
    public static function search(string $term, string $locale): Collection
    {
        $fold = fn (string $s) => mb_strtolower(Str::ascii($s));
        $words = array_filter(explode(' ', $fold(Str::squish($term))), fn ($w) => mb_strlen($w) > 1);
        if (! $words) {
            return collect();
        }

        return collect(self::texts($locale))->flatMap(function (string $text, string $chapter) use ($words, $fold, $locale) {
            $title = self::title($text, $chapter);

            return collect(self::render($text, $locale)->sections())
                ->filter(fn ($s) => Str::containsAll($fold($s['heading'].' '.$s['text']), $words))
                ->map(fn ($s) => ['chapter' => $chapter, 'title' => $title, 'heading' => $s['heading'], 'anchor' => $s['anchor'], 'snippet' => self::snippet($s['text'], $words, $fold)]);
        })->values();
    }

    private static function snippet(string $text, array $words, callable $fold): string
    {
        $at = collect($words)->map(fn ($w) => mb_strpos($fold($text), $w))->filter(fn ($p) => $p !== false)->min() ?? 0;
        $from = max(0, $at - 60);

        return ($from ? '… ' : '').trim(mb_substr($text, $from, 180)).(mb_strlen($text) > $from + 180 ? ' …' : '');
    }
}
