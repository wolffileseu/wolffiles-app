<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class WikiArticle extends Model
{
    use SoftDeletes;

    /** Sprachen, in denen Artikel stehen können: die der Oberfläche */
    public const LOCALES = ['de', 'en', 'fr', 'nl', 'pl', 'cs', 'fi', 'tr'];

    protected $fillable = [
        'title', 'slug', 'namespace', 'locale', 'content', 'wikitext', 'excerpt',
        'wiki_category_id', 'user_id', 'approved_by', 'status', 'tags',
        'title_translations', 'view_count', 'revision_count', 'is_locked',
        'is_redirect', 'redirect_target',
        'is_featured', 'attachments', 'published_at',
    ];

    protected $casts = [
        'tags'               => 'array',
        'title_translations' => 'array',
        'attachments'        => 'array',
        'is_locked'          => 'boolean',
        'is_redirect'        => 'boolean',
        'is_featured'        => 'boolean',
        'published_at'       => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(function ($article) {
            $article->namespace = $article->namespace ?: 'main';
            $article->locale = $article->locale ?: 'en';
            if (empty($article->slug)) {
                $article->slug = Str::slug($article->title);
                $base = $article->slug;
                $counter = 1;
                while (static::where('namespace', $article->namespace)
                             ->where('slug', $article->slug)->exists()) {
                    $article->slug = $base . '-' . $counter++;
                }
            }
            if (empty($article->excerpt) && !empty($article->content)) {
                $article->excerpt = Str::limit(strip_tags($article->content), 300);
            }
        });
    }

    protected function content(): Attribute
    {
        // Wiki-Content wird von App\Services\Wiki\WikitextParser generiert.
        // Der Parser escaped User-Input bereits sauber (htmlspecialchars) und gibt
        // nur kontrollierte HTML-Tags aus - kein zusaetzliches Purifier-Cleaning noetig.
        // (Frueher: Purifier::clean(), strippte aber figure/figcaption/HTML5-Tags weg.)
        return Attribute::make(
            set: fn (?string $value) => $value,
        );
    }

    // ===== Scopes =====

    public function scopePublished($query)
    {
        return $query->where('status', 'published')->whereNotNull('published_at');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /** Wartet auf das Team: neuer Artikel oder vorgeschlagene Änderung */
    public function scopeWaiting($query)
    {
        return $query->where(fn ($q) => $q->where('status', 'pending')->orWhereHas('pendingEdits'));
    }

    public function scopeInNamespace($query, string $namespace)
    {
        return $query->where('namespace', $namespace);
    }

    public function scopeMain($query)
    {
        return $query->where('namespace', 'main');
    }

    /** Artikel einer Kategorie: Hauptkategorie oder [[Category:…]] im Text */
    public function scopeInCategory($query, int $id)
    {
        return $query->where(fn ($q) => $q->where('wiki_category_id', $id)
            ->orWhereHas('categoriesM2M', fn ($c) => $c->where('wiki_categories.id', $id)));
    }

    /** Für Listen: Titel und Kurztexte aller Sprachen, ohne die langen Texte */
    public function scopeForList($query)
    {
        return $query->select(['id', 'title', 'slug', 'locale', 'excerpt', 'wiki_category_id', 'user_id', 'tags', 'view_count', 'is_redirect', 'is_featured', 'updated_at'])
            ->with('translations:id,wiki_article_id,locale,title,excerpt,updated_at');
    }

    /** Sucht in allen Sprachen; Treffer im Titel zuerst. */
    public function scopeSearch($query, string $text)
    {
        $like = '%' . addcslashes($text, '%_\\') . '%';
        $inTitle = fn ($q) => $q->where('title', 'like', $like)->orWhereHas('translations', fn ($t) => $t->where('title', 'like', $like));

        return $query->where(fn ($q) => $inTitle($q)->orWhere('wikitext', 'like', $like)->orWhere('excerpt', 'like', $like)
            ->orWhereHas('translations', fn ($t) => $t->where('wikitext', 'like', $like)->orWhere('excerpt', 'like', $like)))
            ->orderByRaw('CASE WHEN title LIKE ? THEN 0 WHEN EXISTS (SELECT 1 FROM wiki_article_translations t WHERE t.wiki_article_id = wiki_articles.id AND t.title LIKE ?) THEN 0 ELSE 1 END', [$like, $like]);
    }

    // ===== Relationships =====

    public function category()
    {
        return $this->belongsTo(WikiCategory::class, 'wiki_category_id');
    }

    public function categoriesM2M()
    {
        return $this->belongsToMany(
            WikiCategory::class,
            'wiki_article_category',
            'wiki_article_id',
            'wiki_category_id'
        );
    }

    public function user()
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function revisions()
    {
        return $this->hasMany(WikiRevision::class)->orderByDesc('revision_number');
    }

    /** Vorgeschlagene Änderungen, die noch geprüft werden */
    public function pendingEdits()
    {
        return $this->hasMany(WikiEdit::class)->where('status', 'pending');
    }

    public function media()
    {
        return $this->hasMany(WikiMedia::class);
    }

    public function translations()
    {
        return $this->hasMany(WikiArticleTranslation::class);
    }

    public function talkThreads()
    {
        return $this->hasMany(WikiTalkThread::class)
                    ->orderByDesc('is_pinned')
                    ->orderByDesc('last_reply_at');
    }

    public function incomingLinks()
    {
        return $this->hasMany(WikiLink::class, 'to_article_id');
    }

    public function outgoingLinks()
    {
        return $this->hasMany(WikiLink::class, 'from_article_id');
    }

    public function redirectsHere()
    {
        return $this->hasMany(WikiRedirect::class, 'to_article_id');
    }

    public function comments()
    {
        return $this->morphMany(Comment::class, 'commentable');
    }

    // ===== Methods =====

    /** Text einer Sprache speichern; Revision, HTML und Links entstehen dabei von selbst. */
    public function writeText(string $locale, array $text): void
    {
        if ($locale === $this->locale) {
            $this->fill($text)->save();
        } else {
            $this->translations()->firstOrNew(['locale' => $locale])->fill($text)->save();
        }
        $this->unsetRelation('translations');
    }

    public function getUrlAttribute(): string
    {
        return route('wiki.show', $this->slug);
    }

    /** Eine vorhandene Sprache zum Haupttext machen; die bisherige bleibt als Übersetzung stehen. */
    public function setMainLanguage(string $locale): void
    {
        $text = $this->translations()->where('locale', $locale)->first();
        if ($text && $this->locale !== $locale) {
            $this->fill(['locale' => $locale, 'title' => $text->title, 'wikitext' => $text->wikitext, 'excerpt' => $text->excerpt])->save();
            $this->unsetRelation('translations');
        }
    }

    /** Text in der Sprache des Besuchers, sonst Englisch, sonst Deutsch, sonst irgendeine. Nie null. */
    public function textFor(?string $locale = null): WikiArticleTranslation
    {
        foreach ([$locale ?? app()->getLocale(), 'en', 'de'] as $want) {
            if ($found = $this->translations->firstWhere('locale', $want)) {
                return $found;
            }
        }

        return $this->translations->first() ?? (new WikiArticleTranslation)->forceFill([
            'wiki_article_id' => $this->id, 'locale' => $this->locale ?? 'en', 'title' => $this->title,
            'excerpt' => $this->excerpt, 'wikitext' => $this->wikitext ?? $this->content, 'updated_at' => $this->updated_at,
        ]);
    }

    public function localizedTitle(?string $locale = null): string
    {
        return $this->textFor($locale)->title ?: $this->title;
    }

    public function localizedExcerpt(?string $locale = null): string
    {
        return $this->textFor($locale)->summary();
    }

    public function translation(string $locale): ?WikiArticleTranslation
    {
        if ($this->relationLoaded('translations')) {
            return $this->translations->firstWhere('locale', $locale);
        }
        return $this->translations()->where('locale', $locale)->first();
    }

    public function availableLocales(): array
    {
        if ($this->relationLoaded('translations')) {
            return $this->translations->pluck('locale')->all();
        }
        return $this->translations()->pluck('locale')->all();
    }
}
