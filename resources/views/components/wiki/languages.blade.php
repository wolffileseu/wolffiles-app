@props(['article', 'shown'])
@php $locales = $article->availableLocales(); @endphp

@if(count($locales) > 1)
    <nav class="wiki-languages">
        <span>{{ __('wiki.this_page_in') }}:</span>
        @foreach($locales as $l)
            @if($l === $shown)
                <strong lang="{{ $l }}" aria-current="true">{{ config("languages.{$l}.name") ?? $l }}</strong>
            @else
                <a href="{{ route('wiki.show', ['slug' => $article->slug, 'lang' => $l]) }}" lang="{{ $l }}" hreflang="{{ $l }}">{{ config("languages.{$l}.name") ?? $l }}</a>
            @endif
        @endforeach
    </nav>
@endif
