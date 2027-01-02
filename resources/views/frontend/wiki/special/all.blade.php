<x-layouts.wiki :title="__('site.all_pages')" :article="null" page-type="article">
    <h1 class="wiki-firstheading">{{ __('site.all_pages') }}</h1>
    <div class="wiki-subtitle">
        {{ __('site.alphabetical_list_of_all_wiki_articles') }}
        @if($namespace !== 'main') {{ __('site.namespace_name', ['name' => $namespace]) }} @endif
    </div>

    <nav class="wiki-letters" aria-label="A–Z">
        <a href="{{ route('wiki.special.all') }}" @if($startsWith === '') aria-current="true" @endif>{{ __('messages.all') }}</a>
        @foreach($letters as $l)
            <a href="{{ route('wiki.special.all', ['from' => $l]) }}" @if($startsWith === $l) aria-current="true" @endif>{{ $l }}</a>
        @endforeach
    </nav>

    @if($groups->isEmpty())
        <p>
            {{ __('site.no_pages_found') }}
            @if($startsWith) {{ __('site.starting_with_text', ['text' => $startsWith]) }} @endif
        </p>
    @endif
    @foreach($groups as $letter => $list)
        <section class="wiki-lettergroup">
            <h2>{{ $letter }}</h2>
            <ul class="wiki-columns">
                @foreach($list as $a)
                    <li>
                        <a href="{{ route('wiki.show', $a->slug) }}">{{ $a->localizedTitle() }}</a>
                        @if($a->is_redirect)<small>{{ __('site.redirect_2') }}</small>@endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach

    <p class="wiki-subtitle">{{ __('site.n_pages_in_total', ['n' => $total]) }}</p>
</x-layouts.wiki>
