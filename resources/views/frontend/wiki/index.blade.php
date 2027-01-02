@php
    $heading = match (true) {
        $search !== '' => __('wiki.search_results', ['text' => $search]),
        $tag !== '' => __('wiki.tagged', ['tag' => $tag]),
        default => $category->localized_name,
    };
    $total = $groups ? $groups->flatten(1)->count() : $articles->total();
@endphp

<x-layouts.wiki :title="$heading" :article="null" :category="$category?->slug"
    :seo="['title' => __('seo.wiki_title', ['title' => $heading]), 'empty' => $total === 0]
        + ($category && $search === '' ? ['description' => Str::limit((string) $category->localized_description, 160) ?: __('seo.wiki_category_text', ['name' => $category->localized_name]), 'canonical' => route('wiki.index', ['category' => $category->slug]), 'paged' => false] : [])">
    <h1 class="wiki-firstheading">{{ $heading }}</h1>
    @if($category && $search === '' && filled($category->localized_description))
        <p class="wiki-intro">{{ $category->localized_description }}</p>
    @endif
    <div class="wiki-subtitle">{{ trans_choice('wiki.articles', $total, ['n' => $total]) }}</div>

    @if($total === 0)
        <p>{{ __('wiki.no_results') }} <a class="wiki-link" href="{{ route('wiki.special.categories') }}">{{ __('wiki.all_categories') }}</a></p>
    @elseif($groups)
        @if($groups->count() > 4)
            <nav class="wiki-letters" aria-label="A–Z">
                @foreach($groups->keys() as $letter)<a href="#{{ $letter === '#' ? '0-9' : $letter }}">{{ $letter }}</a>@endforeach
            </nav>
        @endif
        @foreach($groups as $letter => $list)
            <section id="{{ $letter === '#' ? '0-9' : $letter }}" class="wiki-lettergroup">
                @if($groups->count() > 4)<h2>{{ $letter }}</h2>@endif
                <x-wiki.list :articles="$list" />
            </section>
        @endforeach
    @else
        <x-wiki.list :articles="$articles" category />
        <div class="wiki-pages">{{ $articles->links() }}</div>
    @endif
</x-layouts.wiki>
