<x-layouts.app :title="$category->name">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        {{-- Breadcrumb --}}
        <nav class="text-sm text-gray-400 mb-6">
            <a href="{{ route('home') }}" class="hover:text-amber-400">{{ __('messages.home') }}</a> /
            <a href="{{ route('categories.index') }}" class="hover:text-amber-400">{{ __('messages.categories') }}</a> /
            @if($category->parent)
                <a href="{{ route('categories.show', $category->parent) }}" class="hover:text-amber-400">{{ $category->parent->name }}</a> /
            @endif
            <span class="text-gray-300">{{ $category->name_translations[app()->getLocale()] ?? $category->name }}</span>
        </nav>

        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-3xl font-bold text-white">{{ $category->name_translations[app()->getLocale()] ?? $category->name }}</h1>
                @if($category->description)
                    <p class="text-gray-400 mt-2">{{ $category->description }}</p>
                @endif
            </div>
            <div class="flex items-center gap-3">
                <span class="bg-gray-700 text-gray-300 px-4 py-2 rounded-full text-sm">
                    {{ $files->total() }} {{ __('messages.files') }}
                </span>
                @include('components.sort-dropdown', ['currentSort' => request('sort', 'newest')])
            </div>
        </div>

        {{-- Subcategories --}}
        @if($category->children->isNotEmpty())
            <div class="flex flex-wrap gap-2 mb-6">
                @foreach($category->children as $child)
                    <a href="{{ route('categories.show', $child) }}"
                       class="bg-gray-700/50 hover:bg-gray-700 text-gray-300 hover:text-amber-400 px-4 py-2 rounded-lg text-sm transition-colors">
                        {{ $child->name_translations[app()->getLocale()] ?? $child->name }}
                        <span class="text-gray-500 ml-1">({{ $child->approved_files_count ?? 0 }})</span>
                    </a>
                @endforeach
            </div>
        @endif

        @include('components.type-filter', ['typeCounts' => $typeCounts])

        {{-- Files Grid --}}
        @if($files->isEmpty())
            <div class="bg-gray-800 rounded-lg border border-gray-700 p-12 text-center">
                <svg class="w-16 h-16 text-gray-600 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                </svg>
                <p class="text-gray-400 text-lg">{{ __('messages.no_files_in_category') }}</p>
            </div>
        @else
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                @foreach($files as $file)
                    @include('components.file-card', ['file' => $file])
                @endforeach
            </div>

            {{-- Pagination --}}
            <div class="mt-8">
                {{ $files->links() }}
            </div>
        @endif
    </div>
</x-layouts.app>
