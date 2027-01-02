<x-layouts.wiki :title="__('site.all_pages')" :article="null" page-type="article">
    <h1 class="wiki-firstheading">{{ __('site.all_pages') }}</h1>
    <div class="wiki-subtitle">
        {{ __('site.alphabetical_list_of_all_wiki_articles') }}
        @if($namespace !== 'main') {{ __('site.namespace_name', ['name' => $namespace]) }} @endif
    </div>

    <div class="wiki-bodycontent">
        {{-- Alphabet-Navi --}}
        <div style="margin-bottom: 1rem; font-size: 13px;">
            <a href="{{ route('wiki.special.all') }}">{{ __('messages.all') }}</a> ·
            @foreach($letters as $l)
                <a href="{{ route('wiki.special.all', ['from' => $l]) }}"
                   style="margin: 0 2px; {{ $startsWith === $l ? 'font-weight: bold; color: var(--wiki-heading);' : '' }}">{{ $l }}</a>
            @endforeach
        </div>

        @if($articles->isEmpty())
            <p>
                {{ __('site.no_pages_found') }}
                @if($startsWith) {{ __('site.starting_with_text', ['text' => $startsWith]) }} @endif.
            </p>
        @else
            <ul class="wiki-list" style="column-count: 3; column-gap: 2rem;">
                @foreach($articles as $a)
                    <li>
                        <a href="{{ route('wiki.show', $a->slug) }}">{{ $a->title }}</a>
                        @if($a->is_redirect)
                            <small style="color: var(--wiki-text-muted);">{{ __('site.redirect_2') }}</small>
                        @endif
                    </li>
                @endforeach
            </ul>

            {{ $articles->links() }}

            <p style="margin-top: 1rem; color: var(--wiki-text-muted); font-size: 12px;">
                {{ __('site.n_pages_in_total', ['n' => $articles->total()]) }}
            </p>
        @endif
    </div>
</x-layouts.wiki>
