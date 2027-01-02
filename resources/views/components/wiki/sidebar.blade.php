@props(['article' => null])

@php
    $availableLocales = $article && method_exists($article, 'availableLocales')
        ? $article->availableLocales()
        : [];
    $localeNames = ['de'=>'Deutsch','en'=>'English','fr'=>'Français','nl'=>'Nederlands','pl'=>'Polski','tr'=>'Türkçe'];
@endphp

{{-- Search --}}
<div class="wiki-search">
    <form method="GET" action="{{ route('wiki.index') }}">
        <input type="search" name="q" placeholder="{{ __('site.search_wiki') }}" value="{{ request('q') }}">
    </form>
</div>

{{-- Navigation --}}
<h6>{{ __('site.navigation') }}</h6>
<ul>
    <li><a href="{{ route('wiki.index') }}">📖 {{ __('site.main_page') }}</a></li>
    <li><a href="{{ route('wiki.special.recent') }}">🕒 {{ __('site.recent_changes') }}</a></li>
    <li><a href="{{ route('wiki.special.random') }}">🎲 {{ __('site.random_page') }}</a></li>
    <li><a href="{{ route('wiki.special.all') }}">📚 {{ __('site.all_pages') }}</a></li>
</ul>

{{-- Tools (article-context) --}}
@if($article)
    <h6>{{ __('site.tools') }}</h6>
    <ul>
        <li><a href="{{ route('wiki.special.whatlinkshere', $article->slug) }}">🔗 {{ __('site.what_links_here') }}</a></li>
        <li><a href="{{ route('wiki.history', $article->slug) }}">📜 {{ __('site.version_history') }}</a></li>
        <li><a href="#" title="{{ __('site.permalink') }}">🔗 {{ __('site.permalink') }}</a></li>
        @auth
            @can('update', $article)
                <li><a href="{{ \App\Support\AdminUrl::to('wiki-articles/' . $article->slug . '/edit') }}">✏️ {{ __('site.edit_admin') }}</a></li>
            @endcan
        @endauth
    </ul>
@endif

{{-- Sprachen --}}
@if(!empty($availableLocales))
    <h6>{{ __('site.in_other_languages') }}</h6>
    <ul>
        @foreach($availableLocales as $loc)
            @if($loc !== app()->getLocale())
                <li><a href="{{ request()->fullUrlWithQuery(['lang' => $loc, 'locale' => null]) }}">{{ $localeNames[$loc] ?? $loc }}</a></li>
            @endif
        @endforeach
    </ul>
@endif

{{-- Theme Toggle --}}
<h6>{{ __('site.ad') }}</h6>
<button type="button" class="wiki-theme-toggle">☀️ {{ __('messages.light_mode') }}</button>

{{-- Custom slot content --}}
{{ $slot }}
