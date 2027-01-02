<x-layouts.wiki :title="__('wiki.all_categories')" :article="null"
    :seo="['description' => __('wiki.categories_intro'), 'title' => __('seo.wiki_title', ['title' => __('wiki.all_categories')]), 'canonical' => route('wiki.special.categories')]">
    <h1 class="wiki-firstheading">{{ __('wiki.all_categories') }}</h1>
    <p class="wiki-intro">{{ __('wiki.categories_intro') }}</p>

    @if($categories->isEmpty())
        <p>{{ __('site.no_wiki_articles_yet') }}</p>
    @endif
    <div class="wiki-topics">
        @foreach($categories as $c)
            <section>
                <h2><a href="{{ route('wiki.index', ['category' => $c->slug]) }}">{{ $c->localized_name }}</a> <small>{{ $c->article_count }}</small></h2>
                @if(filled($c->localized_description))<p>{{ $c->localized_description }}</p>@endif
                <ul>
                    @foreach($c->top as $a)
                        <li><a href="{{ route('wiki.show', $a->slug) }}">{{ $a->localizedTitle() }}</a></li>
                    @endforeach
                </ul>
                @if($c->article_count > $c->top->count())
                    <a class="wiki-more" href="{{ route('wiki.index', ['category' => $c->slug]) }}">{{ __('wiki.show_all') }} →</a>
                @endif
            </section>
        @endforeach
    </div>
</x-layouts.wiki>
