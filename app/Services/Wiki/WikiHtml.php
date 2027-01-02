<?php

namespace App\Services\Wiki;

use App\Models\WikiArticle;
use App\Models\WikiRedirect;
use App\Support\AdminUrl;

/**
 * Letzter Schritt vor der Anzeige: was vom Besucher oder vom Stand des Wikis abhängt und deshalb
 * nicht im gemerkten HTML stehen darf.
 */
class WikiHtml
{
    private const LINK = '~<a href="(/wiki/([^"#]+)[^"]*)" class="wikilink[^"]*"(?: title="[^"]*")?>~';

    /** @param  ?WikiArticle  $editable  gesetzt, wenn der Besucher den Artikel bearbeiten darf */
    public static function present(string $html, string $locale, ?WikiArticle $editable = null): string
    {
        return self::links($editable ? self::editLinks($html, $locale, $editable) : $html, $locale);
    }

    /** Links auf fehlende Seiten rot; eine Abfrage für alle, damit neue Seiten sofort richtig erscheinen. */
    private static function links(string $html, string $locale): string
    {
        if (! preg_match_all(self::LINK, $html, $m)) {
            return $html;
        }
        $known = WikiArticle::published()->main()->whereIn('slug', array_values(array_unique($m[2])))->pluck('slug')
            ->merge(WikiRedirect::where('namespace', 'main')->whereIn('from_slug', array_values(array_unique($m[2])))->pluck('from_slug'))->flip();
        $missing = ' title="'.e(__('wiki.page_missing', [], $locale)).'"';

        return preg_replace_callback(self::LINK, fn ($l) => '<a href="'.$l[1].'" class="wikilink'
            .(isset($known[$l[2]]) ? '"' : ' wikilink-new"'.$missing).'>', $html);
    }

    private static function editLinks(string $html, string $locale, WikiArticle $article): string
    {
        $url = e(AdminUrl::to('wiki-articles/'.rawurlencode($article->slug).'/edit'));
        $label = e(__('wiki.edit', [], $locale));
        $n = 0;

        return preg_replace_callback('~(<h([1-6]) id="[^"]*" class="wiki-heading">.*?)</h\2>~s', function ($m) use ($url, $label, &$n) {
            $n++;

            return $m[1].'<span class="wiki-editsection">[<a href="'.$url.'#section-'.$n.'" data-section="'.$n.'" class="wiki-editsection-link">'.$label.'</a>]</span></h'.$m[2].'>';
        }, $html);
    }
}
