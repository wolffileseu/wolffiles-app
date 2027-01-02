<?php

namespace App\Observers;

use App\Models\WikiArticle;
use App\Models\WikiArticleTranslation;
use App\Models\WikiCategory;
use App\Models\WikiLink;
use App\Models\WikiRevision;
use App\Services\Wiki\ParseResult;
use App\Services\Wiki\WikitextParser;

/** Für jede Sprache gleich: HTML, Kurztext, Revision, Kategorien und Link-Verzeichnis. */
class WikiArticleTranslationObserver
{
    public function saving(WikiArticleTranslation $text): void
    {
        $text->parsed = null;
        if (WikiArticleObserver::$suspendAutoRender || ! $text->isDirty(['wikitext', 'locale'])) {
            return;
        }
        $text->parsed = WikitextParser::make(['locale' => $text->locale, 'article_id' => $text->wiki_article_id])->parse((string) $text->wikitext);

        // Ein Kurztext, der nur der alte Textanfang war, geht mit
        $old = $text->getOriginal('content_html');
        if (blank($text->excerpt) || ($old && ! $text->isDirty('excerpt') && $text->excerpt === WikitextParser::excerpt($old))) {
            $text->excerpt = WikitextParser::excerpt($text->parsed->html) ?: null;
        }
        $text->content_html = $text->parsed->html;
        $text->updated_by = WikiRevision::author() ?? $text->updated_by;
    }

    public function updating(WikiArticleTranslation $text): void
    {
        if ($text->isDirty(['title', 'wikitext'])) {
            $this->keepOriginal($text);
        }
    }

    public function saved(WikiArticleTranslation $text): void
    {
        if (WikiArticleObserver::$suspendAutoRender || ! $article = $text->article) {
            return;
        }
        if ($text->parsed || $text->wasChanged('title')) {
            WikiRevision::add($article, $text);
        }
        if ($text->parsed) {
            $this->index($article, $text->locale, $text->parsed);
            $text->parsed = null;
        }
    }

    public function deleting(WikiArticleTranslation $text): void
    {
        $this->keepOriginal($text);
        WikiLink::where('from_article_id', $text->wiki_article_id)->where('locale', $text->locale)->delete();
    }

    /** Der alte Text steht danach sicher in den Revisionen, auch wenn er aus der Zeit davor stammt. */
    private function keepOriginal(WikiArticleTranslation $text): void
    {
        $original = (new WikiArticleTranslation)->forceFill($text->getRawOriginal());
        $last = WikiRevision::where('wiki_article_id', $original->wiki_article_id)->where('locale', $original->locale)
            ->whereNotNull('wikitext')->orderByDesc('revision_number')->first();
        if ($text->article && filled($original->wikitext) && ($last?->wikitext !== $original->wikitext || $last->title !== $original->title)) {
            WikiRevision::add($text->article, $original, 'Previous text');
        }
    }

    private function index(WikiArticle $article, string $locale, ParseResult $parsed): void
    {
        if ($ids = WikiCategory::named($parsed->categories)->pluck('id')->unique()->all()) {
            $article->categoriesM2M()->syncWithoutDetaching($ids);
        }

        WikiLink::where('from_article_id', $article->id)->where('locale', $locale)->delete();
        $links = collect($parsed->links)->unique(fn ($l) => $l['namespace'].':'.$l['slug']);
        $known = WikiArticle::whereIn('slug', $links->pluck('slug'))->get(['id', 'namespace', 'slug'])
            ->mapWithKeys(fn ($a) => [$a->namespace.':'.$a->slug => $a->id]);
        WikiLink::insert($links->map(fn ($l) => [
            'from_article_id' => $article->id,
            'to_article_id' => $known[$l['namespace'].':'.$l['slug']] ?? null,
            'to_namespace' => $l['namespace'],
            'to_slug' => $l['slug'],
            'locale' => $locale,
            'created_at' => now(),
            'updated_at' => now(),
        ])->values()->all());
    }
}
