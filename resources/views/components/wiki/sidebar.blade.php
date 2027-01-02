@props(['article' => null, 'category' => null])

{{-- Search --}}
<div class="wiki-search">
    <form method="GET" action="{{ route('wiki.index') }}">
        <input type="search" name="q" placeholder="{{ __('site.search_wiki') }}" aria-label="{{ __('site.search_wiki') }}" value="{{ request()->string('q') }}">
    </form>
</div>

{{-- Navigation --}}
<h6>{{ __('site.navigation') }}</h6>
<ul>
    <li><a href="{{ route('wiki.index') }}">📖 {{ __('site.main_page') }}</a></li>
    <li><a href="{{ route('wiki.special.recent') }}">🕒 {{ __('site.recent_changes') }}</a></li>
    <li><a href="{{ route('wiki.special.random') }}">🎲 {{ __('site.random_page') }}</a></li>
    <li><a href="{{ route('wiki.special.all') }}">📚 {{ __('site.all_pages') }}</a></li>
    @auth
        <li><a href="{{ route('wiki.create') }}">➕ {{ __('site.create_article') }}</a></li>
    @endauth
</ul>

{{-- Kategorien --}}
<h6><a href="{{ route('wiki.special.categories') }}">{{ __('wiki.all_categories') }}</a></h6>
<ul class="wiki-catnav">
    @foreach(\App\Models\WikiCategory::withCounts()->where('article_count', '>', 0) as $c)
        <li><a href="{{ route('wiki.index', ['category' => $c->slug]) }}" @if($c->slug === $category) aria-current="true" @endif><span>{{ $c->localized_name }}</span> <small>{{ $c->article_count }}</small></a></li>
    @endforeach
</ul>

{{-- Tools (article-context) --}}
@if($article)
    <h6>{{ __('site.tools') }}</h6>
    <ul>
        <li><a href="{{ route('wiki.special.whatlinkshere', $article->slug) }}">🔗 {{ __('site.what_links_here') }}</a></li>
        <li><a href="{{ route('wiki.history', $article->slug) }}">📜 {{ __('site.version_history') }}</a></li>
        <li><a href="{{ route('wiki.show', $article->slug) }}">🔗 {{ __('site.permalink') }}</a></li>
        @auth
            @can('update', $article)
                <li><a href="{{ \App\Support\AdminUrl::to('wiki-articles/' . $article->slug . '/edit') }}">✏️ {{ __('site.edit_admin') }}</a></li>
            @endcan
        @endauth
    </ul>
@endif

{{-- Theme Toggle --}}
<h6>{{ __('wiki.display') }}</h6>
<button type="button" class="wiki-theme-toggle" data-light="☀️ {{ __('wiki.light_mode') }}" data-dark="🌙 {{ __('wiki.dark_mode') }}">☀️ {{ __('wiki.light_mode') }}</button>

{{-- Custom slot content --}}
{{ $slot }}
