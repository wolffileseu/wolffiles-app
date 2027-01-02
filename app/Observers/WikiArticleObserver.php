<?php

namespace App\Observers;

use App\Models\WikiArticle;
use App\Models\WikiLink;
use App\Models\WikiRedirect;
use App\Services\Wiki\WikitextParser;

/** Hält den Haupttext in wiki_articles und seine Zeile in wiki_article_translations gleich. */
class WikiArticleObserver
{
    /**
     * Master-Switch: nicht auto-rendern (z.B. bei seeder).
     * Falls man programmatisch updaten will ohne re-render: WikiArticle::withoutEvents(fn() => ...).
     */
    public static bool $suspendAutoRender = false;

    public function saving(WikiArticle $article): void
    {
        if (self::$suspendAutoRender || ! $article->isDirty('wikitext') || blank($article->wikitext)) {
            return;
        }
        $parsed = WikitextParser::make([
            'locale' => $article->locale ?? 'en',
            'article_id' => $article->id,
            'namespace' => $article->namespace ?? 'main',
        ])->parse($article->wikitext);

        $article->is_redirect = $parsed->redirectTo !== null;
        $article->redirect_target = $parsed->redirectTo;
        if (blank($article->excerpt)) {
            $article->excerpt = WikitextParser::excerpt($parsed->html);
        }
        $article->content = $parsed->html;
    }

    public function saved(WikiArticle $article): void
    {
        if (self::$suspendAutoRender) {
            return;
        }
        if ($article->wasRecentlyCreated || $article->wasChanged('slug')) {
            // Links, die schon auf diese Seite warten
            WikiLink::whereNull('to_article_id')->where('to_namespace', $article->namespace)->where('to_slug', $article->slug)
                ->update(['to_article_id' => $article->id]);
        }
        if (! $article->wasRecentlyCreated && $article->wasChanged('slug')) {
            // Alte Adressen führen weiter zum Artikel
            WikiRedirect::where('namespace', $article->namespace)->where('from_slug', $article->slug)->delete();
            WikiRedirect::updateOrCreate(['namespace' => $article->namespace, 'from_slug' => $article->getOriginal('slug')], ['to_article_id' => $article->id, 'created_by' => auth()->id()]);
        }
        if (blank($article->wikitext) || ! ($article->wasRecentlyCreated || $article->wasChanged(['wikitext', 'title', 'excerpt', 'locale']))) {
            return;
        }

        // Nur die Sprache war falsch eingetragen: die Zeile zieht mit um
        $old = $article->getOriginal('locale');
        if ($old && $old !== $article->locale && ! $article->translations()->where('locale', $article->locale)->exists()) {
            $article->translations()->where('locale', $old)->first()?->update(['locale' => $article->locale]);
        }

        $text = $article->translations()->firstOrNew(['locale' => $article->locale]);
        $text->fill(['title' => $article->title, 'wikitext' => $article->wikitext]);
        if (($article->wasRecentlyCreated || $article->wasChanged('excerpt')) && filled($article->excerpt)) {
            $text->excerpt = $article->excerpt;
        }
        $text->setRelation('article', $article)->save();
    }
}
