<?php

namespace App\Models;

use App\Services\Wiki\ParseResult;
use App\Services\Wiki\WikitextParser;
use Illuminate\Database\Eloquent\Model;

/** Titel und Text eines Artikels in einer Sprache; die Hauptsprache steht hier genauso wie jede andere. */
class WikiArticleTranslation extends Model
{
    protected $table = 'wiki_article_translations';

    protected $fillable = [
        'wiki_article_id', 'locale', 'title', 'excerpt', 'wikitext', 'content_html', 'updated_by',
    ];

    /** Ergebnis des Parsers zwischen „saving“ und „saved“ */
    public ?ParseResult $parsed = null;

    public function article()
    {
        return $this->belongsTo(WikiArticle::class, 'wiki_article_id');
    }

    public function editor()
    {
        return $this->belongsTo(User::class, 'updated_by')->withTrashed();
    }

    /** Fertiges HTML; fehlt es (nach einem Umbau des Parsers), wird es hier einmal erzeugt und gemerkt. */
    public function html(): string
    {
        if ($this->content_html === null) {
            $this->content_html = WikitextParser::make(['locale' => $this->locale, 'article_id' => $this->wiki_article_id])
                ->parse((string) $this->wikitext)->html;
            if ($this->exists) {
                static::whereKey($this->id)->toBase()->update(['content_html' => $this->content_html]);
            }
        }

        return $this->content_html;
    }

    /** Kurzbeschreibung als reiner Text; ohne eigene die ersten Sätze. */
    public function summary(): string
    {
        if (blank($this->excerpt)) {
            // In Listen fehlen die langen Texte
            $full = $this->exists && ! array_key_exists('wikitext', $this->attributes) ? static::find($this->id) : $this;
            $this->excerpt = WikitextParser::excerpt($full->html());
            if ($this->exists && filled($this->excerpt)) {
                static::whereKey($this->id)->toBase()->update(['excerpt' => $this->excerpt]);
            }
        }

        return html_entity_decode(strip_tags((string) $this->excerpt), ENT_QUOTES, 'UTF-8');
    }

    /** Name der Sprache, geschrieben in der Sprache des Besuchers; ohne intl der Eigenname. */
    public static function languageName(string $locale, ?string $in = null): string
    {
        $name = class_exists(\Locale::class) ? \Locale::getDisplayLanguage($locale, $in ?? app()->getLocale()) : '';

        return $name !== '' && $name !== $locale ? $name : (config("languages.{$locale}.name") ?? $locale);
    }
}
