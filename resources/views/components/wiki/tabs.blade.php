@props([
    'article'   => null,
    'activeTab' => 'read',
    'pageType'  => 'article',
])

<div class="wiki-tabs">
    {{-- Linke Gruppe: Article / Talk --}}
    <div class="wiki-tab-group">
        @if($article)
            <a href="{{ route('wiki.show', $article->slug) }}"
               class="wiki-tab {{ $pageType === 'article' ? 'is-active' : '' }}">
                {{ __('site.article') }}
            </a>
            <a href="{{ route('wiki.talk', $article->slug) }}"
               class="wiki-tab {{ $pageType === 'talk' ? 'is-active' : '' }}">
                {{ __('site.discussion') }}
                @if($article->talkThreads->count() > 0)
                    <small>({{ $article->talkThreads->count() }})</small>
                @endif
            </a>
        @else
            <span class="wiki-tab is-active">{{ __('site.special_page') }}</span>
        @endif
    </div>

    {{-- Rechte Gruppe: Read / Edit / History --}}
    @if($article)
        <div class="wiki-tab-group">
            <a href="{{ route('wiki.show', $article->slug) }}"
               class="wiki-tab {{ $activeTab === 'read' ? 'is-active' : '' }}">
                {{ __('site.wiki_read') }}
            </a>
            @auth
                @can('update', $article)
                    <a href="{{ \App\Support\AdminUrl::to('wiki-articles/' . $article->slug . '/edit') }}"
                       class="wiki-tab {{ $activeTab === 'edit' ? 'is-active' : '' }}">
                        {{ __('site.edit') }}
                    </a>
                @endcan
            @endauth
            <a href="{{ route('wiki.history', $article->slug) }}"
               class="wiki-tab {{ $activeTab === 'history' ? 'is-active' : '' }}">
                {{ __('site.version_history') }}
            </a>
        </div>
    @endif
</div>
