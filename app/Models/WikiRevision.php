<?php

namespace App\Models;

use Closure;
use Illuminate\Database\Eloquent\Model;

class WikiRevision extends Model
{
    protected $fillable = [
        'wiki_article_id', 'user_id', 'locale', 'title', 'content', 'wikitext', 'change_summary', 'revision_number',
    ];

    /** @var array{?int, ?string} Wer gerade speichert und was er dazu schreibt */
    private static array $by = [null, null];

    /** Alles, was in $do gespeichert wird, trägt diesen Nutzer und diese Zusammenfassung. */
    public static function as(?int $userId, ?string $summary, Closure $do): mixed
    {
        [$before, self::$by] = [self::$by, [$userId, $summary]];
        try {
            return $do();
        } finally {
            self::$by = $before;
        }
    }

    /** Nächste Revision eines Artikels anhängen. */
    public static function add(WikiArticle $article, WikiArticleTranslation $text, ?string $summary = null): void
    {
        $number = max((int) $article->revision_count, (int) static::where('wiki_article_id', $article->id)->max('revision_number')) + 1;
        static::create([
            'wiki_article_id' => $article->id,
            'user_id' => self::$by[0] ?? auth()->id() ?? $article->user_id,
            'locale' => $text->locale,
            'title' => $text->title,
            'content' => (string) $text->content_html,
            'wikitext' => (string) $text->wikitext,
            'change_summary' => $summary ?? self::$by[1],
            'revision_number' => $number,
        ]);
        WikiArticle::whereKey($article->id)->toBase()->update(['revision_count' => $number]);
        $article->revision_count = $number;
        $article->syncOriginalAttribute('revision_count');
    }

    public static function author(): ?int
    {
        return self::$by[0] ?? auth()->id();
    }

    public function article()
    {
        return $this->belongsTo(WikiArticle::class, 'wiki_article_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
