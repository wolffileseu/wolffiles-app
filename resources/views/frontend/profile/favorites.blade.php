<x-layouts.app :title="__('lists.menu')">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8" x-data>
        <h1 class="text-3xl font-bold text-white mb-8">{{ __('lists.menu') }}</h1>

        <section aria-labelledby="my-lists" class="mb-10">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <h2 id="my-lists" class="text-xl font-semibold text-white">{{ __('lists.my_lists') }} <span class="text-sm font-normal text-gray-400">{{ $lists->count() }} / {{ \App\Models\FileList::MAX_LISTS }}</span></h2>
                <button type="button" @click="$refs.newList.showModal()" aria-haspopup="dialog" class="rounded-lg bg-amber-600 hover:bg-amber-700 px-4 py-2 text-sm font-medium text-white">+ {{ __('lists.new_list') }}</button>
            </div>
            @if($lists->isEmpty())
                <p class="rounded-lg border border-gray-700 bg-gray-800 p-6 text-sm text-gray-400">{{ __('lists.intro') }}</p>
            @else
                <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-4">
                    @foreach($lists as $list)
                        @include('frontend.lists._card', ['owner' => true])
                    @endforeach
                </div>
            @endif
        </section>

        <h2 class="text-xl font-semibold text-white mb-4">{{ __('messages.my_favorites') }} <span class="text-sm font-normal text-gray-400">{{ $favorites->total() }}</span></h2>
        @if($favorites->isEmpty())
            <div class="bg-gray-800 rounded-lg border border-gray-700 p-12 text-center">
                <p class="text-gray-400 text-lg mb-4">{{ __('site.no_favorites_yet') }}</p>
                <a href="{{ route('files.index') }}" class="text-amber-400 hover:text-amber-300">{{ __('messages.browse_files') }} →</a>
            </div>
        @else
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-6">
                @foreach($favorites as $favorite)
                    @if($favorite->file)
                        @include('components.file-card', ['file' => $favorite->file])
                    @endif
                @endforeach
            </div>
            <div class="mt-8">{{ $favorites->links() }}</div>
        @endif

        <dialog x-ref="newList" @click.self="$el.close()" @if($errors->any()) x-init="$el.showModal()" @endif aria-labelledby="new-list-title"
                class="w-[calc(100%-2rem)] max-w-md rounded-lg border border-gray-700 bg-gray-800 p-0 text-gray-100 backdrop:bg-black/60">
            <form method="POST" action="{{ route('lists.store') }}" class="p-5">
                @csrf
                <h2 id="new-list-title" class="mb-4 text-lg font-semibold text-white">{{ __('lists.new_list') }}</h2>
                @include('frontend.lists._fields', ['list' => null])
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" @click="$refs.newList.close()" class="rounded-lg border border-gray-600 px-4 py-2 text-sm text-gray-200 hover:border-gray-400">{{ __('messages.cancel') }}</button>
                    <button class="rounded-lg bg-amber-600 hover:bg-amber-700 px-4 py-2 text-sm font-medium text-white">{{ __('lists.create') }}</button>
                </div>
            </form>
        </dialog>
    </div>
</x-layouts.app>
