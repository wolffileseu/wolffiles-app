<x-layouts.wiki :title="__('site.what_links_to_title', ['title' => $article->title])" :article="$article" page-type="article">
    <h1 class="wiki-firstheading">{{ __('site.what_links_to_title', ['title' => $article->title]) }}</h1>
    <div class="wiki-subtitle">
        {{ __('site.wiki_pages_linking_to') }}
        <a href="{{ route('wiki.show', $article->slug) }}">{{ $article->title }}</a>
    </div>

    <div class="wiki-bodycontent">
        @if($redirects->isNotEmpty())
            <h3 class="wiki-heading">{{ __('site.redirects_to_this_page') }}</h3>
            <ul class="wiki-list">
                @foreach($redirects as $r)
                    <li><code>{{ $r->namespace }}:{{ $r->from_slug }}</code></li>
                @endforeach
            </ul>
        @endif

        <h3 class="wiki-heading">{{ __('site.incoming_links') }}</h3>
        @if($incoming->isEmpty())
            <p>{{ __('site.no_page_links_to_this_article_yet') }}</p>
            <p style="font-size: 12px; color: var(--wiki-text-muted);">
                <em>{{ __('site.note_links_are_indexed_when_an_article_is_saved') }}</em>
            </p>
        @else
            <ul class="wiki-list">
                @foreach($incoming as $link)
                    <li>
                        @if($link->fromArticle)
                            <a href="{{ route('wiki.show', $link->fromArticle->slug) }}">
                                {{ $link->fromArticle->title }}
                            </a>
                            <small style="color: var(--wiki-text-muted);">
                                — {{ $link->fromArticle->user?->name }}
                            </small>
                        @endif
                    </li>
                @endforeach
            </ul>
            {{ $incoming->links() }}
        @endif
    </div>
</x-layouts.wiki>
