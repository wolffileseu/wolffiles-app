<x-layouts.wiki :title="__('wiki.page_missing')" :article="null" :seo="['error' => true]">
    <h1 class="wiki-firstheading">{{ __('wiki.page_missing') }}</h1>
    <p class="wiki-intro">{{ __('wiki.page_missing_text', ['page' => $name]) }}</p>
    @auth
        <p style="margin-bottom: 1.5rem"><a class="wiki-button" href="{{ route('wiki.create', ['title' => $name]) }}" rel="nofollow">{{ __('wiki.write_it') }}</a></p>
    @endauth
    <x-wiki.list :articles="$similar" />
</x-layouts.wiki>
