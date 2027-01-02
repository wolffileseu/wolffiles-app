@php $new = $wikiArticle === null; @endphp
<x-layouts.app :title="$new ? __('site.create_wiki_article') : __('site.edit_wiki')">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <h1 class="text-3xl font-bold text-white mb-8">
            {{ $new ? '📖 '.__('site.create_new_article') : '✏️ '.__('site.edit_article') }}
        </h1>

        @if($waiting)
            <p class="bg-gray-800 border border-amber-600 rounded-lg p-4 mb-6 text-sm text-gray-200">{{ __('wiki.edit_own_pending') }}</p>
        @endif

        <form action="{{ $new ? route('wiki.store') : route('wiki.update', $wikiArticle) }}" method="POST" class="space-y-6">
            @csrf
            @unless($new) @method('PUT') @endunless

            <div class="bg-gray-800 rounded-lg border border-gray-700 p-4 sm:p-6 space-y-4">
                <div>
                    <label for="wiki-locale" class="block text-gray-300 text-sm font-medium mb-2">{{ __('wiki.language') }} *</label>
                    {{-- Beim Bearbeiten lädt die Seite den Text der gewählten Sprache --}}
                    <select name="locale" id="wiki-locale" class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-2"
                            @unless($new) onchange="location.href = '?text=' + this.value" @endunless>
                        @foreach(\App\Models\WikiArticle::LOCALES as $l)
                            <option value="{{ $l }}" @selected(old('locale', $locale) === $l)>{{ config("languages.{$l}.name") }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="wiki-title" class="block text-gray-300 text-sm font-medium mb-2">{{ __('messages.forum_thread_title') }} *</label>
                    <input type="text" name="title" id="wiki-title" value="{{ old('title', $title) }}" required maxlength="255"
                           class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-2">
                </div>

                <div>
                    <label for="wiki-category" class="block text-gray-300 text-sm font-medium mb-2">{{ __('messages.category') }} *</label>
                    <select name="wiki_category_id" id="wiki-category" required
                            class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-2">
                        <option value="">{{ __('site.choose_category') }}</option>
                        @foreach($categories as $cat)
                            <option value="{{ $cat->id }}" @selected(old('wiki_category_id', $category) == $cat->id)>{{ $cat->localized_name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="wiki-content" class="block text-gray-300 text-sm font-medium mb-2">{{ __('site.content_field') }} *</label>
                    <textarea name="content" id="wiki-content" rows="20" required maxlength="200000"
                              class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-2 font-mono text-sm">{{ old('content', $text) }}</textarea>
                    <p class="text-gray-400 text-xs mt-1">{{ __('wiki.wikitext_hint') }}</p>
                </div>

                @if($new)
                    <div>
                        <label for="wiki-tags" class="block text-gray-300 text-sm font-medium mb-2">{{ __('site.tags') }}</label>
                        <input type="text" name="tags" id="wiki-tags" value="{{ old('tags') }}"
                               class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-2"
                               placeholder="{{ __('site.e_g_et_mapping_etpub_comma_separated') }}">
                    </div>
                @else
                    <div>
                        <label for="wiki-summary" class="block text-gray-300 text-sm font-medium mb-2">{{ __('site.description_of_the_change') }}</label>
                        <input type="text" name="change_summary" id="wiki-summary" maxlength="255" value="{{ old('change_summary') }}"
                               class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-2"
                               placeholder="{{ __('site.what_was_changed') }}">
                    </div>
                @endif
            </div>

            @if($errors->any())
                <div class="bg-red-900/50 border border-red-700 rounded-lg p-4">
                    @foreach($errors->all() as $error)
                        <p class="text-red-400 text-sm">{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            <div class="flex flex-wrap gap-4 items-center justify-between">
                <a href="{{ $new ? route('wiki.index') : route('wiki.show', $wikiArticle->slug) }}" class="text-gray-400 hover:text-white text-sm">← {{ __('site.back_to_the_wiki') }}</a>
                <button type="submit" class="bg-amber-600 hover:bg-amber-700 text-white px-6 py-2 rounded-lg font-medium">
                    {{ $new ? __('site.submit_article') : __('site.save_changes') }}
                </button>
            </div>

            <p class="text-gray-400 text-xs text-center">
                {{ __('site.your_article_will_be_published_after_a') }}
            </p>
        </form>
    </div>
</x-layouts.app>
