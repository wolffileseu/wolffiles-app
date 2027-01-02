@php
    use App\Services\Wiki\WikitextParser;

    // Parsen: bevorzugt cached HTML aus translation, sonst frisch parsen
    $locale       = app()->getLocale();
    $translation  = $article->translation($locale) ?? $article->translation('de');
    $cachedHtml   = $translation?->content_html;
    $sourceText   = $translation?->wikitext ?? $article->wikitext ?? $article->content;

    $parser  = WikitextParser::make([
        'locale'       => $locale,
        'article_id'   => $article->id,
        'article_slug' => $article->slug,
        'namespace'    => $article->namespace,
    ]);
    $parsed  = $parser->parse((string) $sourceText);
    $bodyHtml = $cachedHtml ?: $parsed->html;
    $title    = $article->localizedTitle($locale);
@endphp

<x-layouts.wiki :title="$title" :article="$article" active-tab="read" page-type="article">
    <h1 class="wiki-firstheading">{{ $title }}</h1>
    <div class="wiki-subtitle">
        {{ __('site.from_the_wolffiles_wiki_the_free_database_for') }}
    </div>

    @if($parsed->redirectTo)
        <div class="wiki-redirect-notice">
            ↪ {{ __('site.redirect') }} <strong>{{ $parsed->redirectTo }}</strong>
        </div>
    @endif

    <div class="wiki-bodycontent @auth @can('update', $article) wiki-can-edit @endcan @endauth">
        {!! $bodyHtml !!}
    </div>

    {{-- Categories Footer --}}
    @if(!empty($parsed->categories) || $article->categoriesM2M->isNotEmpty())
        <div class="wiki-catfoot">
            <strong>{{ __('site.categories') }}</strong>
            @foreach($article->categoriesM2M as $cat)
                <a href="{{ route('wiki.index', ['category' => $cat->slug]) }}">{{ $cat->name }}</a>
            @endforeach
            @foreach($parsed->categories as $catSlug)
                @if(!$article->categoriesM2M->contains('slug', $catSlug))
                    <a href="{{ route('wiki.index', ['category' => $catSlug]) }}" class="wikilink-new">{{ $catSlug }}</a>
                @endif
            @endforeach
        </div>
    @endif

    {{-- Last edited footer --}}
    <div style="margin-top: 1rem; font-size: 12px; color: var(--wiki-text-muted);">
        {{ __('site.wiki_last_edited', ['date' => $article->updated_at->translatedFormat('d. F Y'), 'time' => $article->updated_at->format('H:i')]) }}
        <strong>{{ $article->user?->name ?? __('site.unknown_lower') }}</strong> {{ __('site.wiki_views_revisions', ['views' => $article->view_count, 'revisions' => $article->revision_count]) }}
    </div>
</x-layouts.wiki>
