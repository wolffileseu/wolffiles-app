@php
    $locale = app()->getLocale();
    $name = fn (string $l) => \App\Models\WikiArticleTranslation::languageName($l);
@endphp

<x-layouts.wiki :title="$text->title" :article="$article" :seo="$seo" active-tab="read" page-type="article">
    <h1 class="wiki-firstheading" lang="{{ $text->locale }}">{{ $text->title }}</h1>
    <div class="wiki-subtitle">
        {{ __('site.from_the_wolffiles_wiki_the_free_database_for') }}
    </div>

    <x-wiki.languages :article="$article" :shown="$text->locale" />

    @if($text->locale !== $locale)
        <p class="wiki-langnote" role="note">{{ __('wiki.not_translated', ['language' => $name($locale), 'shown' => $name($text->locale)]) }}</p>
    @endif

    @if($article->redirect_target)
        <div class="wiki-redirect-notice">
            ↪ {{ __('site.redirect') }}
            <a href="{{ route('wiki.show', Str::slug($article->redirect_target)) }}"><strong>{{ $article->redirect_target }}</strong></a>
        </div>
    @endif

    <div class="wiki-bodycontent @can('update', $article) wiki-can-edit @endcan" lang="{{ $text->locale }}">
        {!! $bodyHtml !!}
    </div>

    @php $cats = collect([$article->category])->filter()->merge($article->categoriesM2M)->unique('id'); @endphp
    @if($cats->isNotEmpty())
        <div class="wiki-catfoot">
            <strong>{{ __('site.categories') }}</strong>
            @foreach($cats as $cat)
                <a href="{{ route('wiki.index', ['category' => $cat->slug]) }}">{{ $cat->localized_name }}</a>
            @endforeach
            @foreach($article->tags ?: [] as $tag)
                <a href="{{ route('wiki.index', ['tag' => $tag]) }}" class="wiki-tag" rel="nofollow">#{{ $tag }}</a>
            @endforeach
        </div>
    @endif

    @if($related->isNotEmpty())
        <nav class="wiki-related" aria-labelledby="wiki-related-title">
            <h2 id="wiki-related-title">{{ __('wiki.more_from', ['name' => $article->category->localized_name]) }}</h2>
            <ul>
                @foreach($related as $a)
                    <li><a href="{{ route('wiki.show', $a->slug) }}">{{ $a->localizedTitle() }}</a></li>
                @endforeach
            </ul>
        </nav>
    @endif

    @if($files->isNotEmpty())
        <nav class="wiki-related" aria-labelledby="wiki-files-title">
            <h2 id="wiki-files-title">{{ __('seo.files_about') }}</h2>
            <ul>
                @foreach($files as $f)
                    <li><a href="{{ route('files.show', $f) }}">{{ $f->display_title }}</a></li>
                @endforeach
            </ul>
        </nav>
    @endif

    {{-- Last edited footer --}}
    @php $edited = $text->updated_at ?? $article->updated_at; @endphp
    <div class="wiki-lastedit">
        {{ __('site.wiki_last_edited', ['date' => $edited->translatedFormat('d. F Y'), 'time' => $edited->format('H:i')]) }}
        <strong>{{ $text->editor?->display_name ?? $article->user?->display_name ?? __('site.unknown_lower') }}</strong> {{ __('site.wiki_views_revisions', ['views' => $article->view_count + 1, 'revisions' => $article->revision_count]) }}
    </div>
</x-layouts.wiki>
