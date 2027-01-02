<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WikiCategory extends Model
{
    protected $fillable = [
        'name', 'slug', 'description', 'icon', 'name_translations', 'description_translations', 'sort_order', 'is_active',
    ];

    protected $casts = [
        'name_translations' => 'array',
        'description_translations' => 'array',
        'is_active' => 'boolean',
    ];

    protected static function booted()
    {
        static::creating(function ($cat) {
            if (empty($cat->slug)) {
                $cat->slug = Str::slug($cat->name);
            }
        });
    }

    public function articles()
    {
        return $this->hasMany(WikiArticle::class);
    }

    public function publishedArticles()
    {
        return $this->hasMany(WikiArticle::class)->published();
    }

    public function getLocalizedNameAttribute(): string
    {
        return self::pick($this->name_translations) ?? $this->name;
    }

    public function getLocalizedDescriptionAttribute(): ?string
    {
        return self::pick($this->description_translations) ?? $this->description;
    }

    /** Gleiche Reihenfolge wie bei den Artikeln: eigene Sprache, Englisch, Deutsch */
    private static function pick(?array $texts): ?string
    {
        foreach ([app()->getLocale(), 'en', 'de'] as $locale) {
            if (filled($texts[$locale] ?? null)) {
                return $texts[$locale];
            }
        }

        return null;
    }

    /** Alle aktiven Kategorien mit article_count, wie scopeInCategory zählt. */
    public static function withCounts(): Collection
    {
        $main = WikiArticle::published()->whereNotNull('wiki_category_id')->pluck('wiki_category_id', 'id')
            ->map(fn ($cat, $id) => "{$id}:{$cat}");
        $extra = DB::table('wiki_article_category')->whereIn('wiki_article_id', WikiArticle::published()->select('id'))
            ->get()->map(fn ($r) => "{$r->wiki_article_id}:{$r->wiki_category_id}");
        $counts = $main->values()->merge($extra)->unique()->countBy(fn ($pair) => Str::after($pair, ':'));

        return static::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            ->each(fn ($c) => $c->setAttribute('article_count', $counts[$c->id] ?? 0));
    }

    /**
     * Kategorien zu den Namen aus [[Category:…]], in jeder Sprache.
     *
     * @param  list<string>  $slugs
     * @return Collection<string, self> nach gesuchtem Namen
     */
    public static function named(array $slugs): Collection
    {
        $all = $slugs ? static::all() : collect();

        return collect($slugs)->mapWithKeys(fn ($slug) => [$slug => $all->first(
            fn ($c) => $c->slug === $slug || in_array($slug, array_map(Str::slug(...), [$c->name, ...array_values($c->name_translations ?? [])]), true)
        )])->filter();
    }
}
