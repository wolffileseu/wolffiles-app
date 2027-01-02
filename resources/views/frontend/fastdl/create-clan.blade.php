<x-layouts.app :title="__('site.create_fast_download')">
<div class="max-w-2xl mx-auto px-4 py-12">

    @php($hasClans = $hasClans ?? false)

    @if($hasClans)
    <div class="mb-6">
        <a href="{{ route('clan.fastdl') }}" class="text-amber-400 hover:text-amber-300 text-sm">← {{ __('site.back_to_my_fast_downloads') }}</a>
    </div>
    @endif

    <div class="text-center mb-8">
        <div class="text-6xl mb-4">🚀</div>
        <h1 class="text-3xl font-bold text-white">{{ __('site.create_your_fast_download') }}</h1>
        <p class="text-gray-400 mt-2">{{ __('site.set_up_a_fast_download_server_for_your_clan_in') }}</p>
    </div>

    @if($games->count() === 0)
    <div class="bg-gray-800/50 border border-gray-700 rounded-xl p-8 text-center">
        <p class="text-gray-300">{{ __('site.you_already_have_a_fast_download_for_every') }} 🎉</p>
        <a href="{{ route('clan.fastdl') }}" class="inline-block mt-4 px-6 py-2 rounded-lg font-medium text-white" style="background:linear-gradient(to right,#f59e0b,#ea580c);">{{ __('site.back_to_dashboard') }}</a>
    </div>
    @else
    <div class="bg-gray-800/50 border border-gray-700 rounded-xl p-8">
        <form action="{{ route('clan.fastdl.store') }}" method="POST">
            @csrf

            <div class="space-y-6">
                <div>
                    <label class="block text-sm font-medium text-gray-300 mb-2">{{ __('site.clan_name') }}</label>
                    <input type="text" name="name" value="{{ old('name') }}" required
                        class="w-full bg-gray-900 border border-gray-600 rounded-lg px-4 py-3 text-white focus:border-amber-500 focus:ring-amber-500"
                        placeholder="{{ __('site.my_awesome_clan') }}">
                    @error('name') <p class="text-red-400 text-sm mt-1">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-300 mb-2">{{ __('site.url_slug') }}</label>
                    <div class="flex items-center">
                        <span class="text-gray-500 text-sm mr-2">dl.wolffiles.eu/</span>
                        <input type="text" name="slug" value="{{ old('slug') }}" required
                            class="flex-1 bg-gray-900 border border-gray-600 rounded-lg px-4 py-3 text-white focus:border-amber-500 focus:ring-amber-500"
                            placeholder="myclan" pattern="[a-z0-9\-_]+" title="{{ __('site.only_lowercase_letters_numbers_dashes_and_2') }}">
                        <span class="text-gray-500 text-sm ml-2">/</span>
                    </div>
                    <p class="text-gray-500 text-xs mt-1">{{ __('site.only_lowercase_letters_numbers_dashes_and') }}</p>
                    @error('slug') <p class="text-red-400 text-sm mt-1">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-300 mb-2">{{ __('messages.cc_game_filter') }}</label>
                    <select name="game_id" required
                        class="w-full bg-gray-900 border border-gray-600 rounded-lg px-4 py-3 text-white focus:border-amber-500 focus:ring-amber-500">
                        @foreach($games as $game)
                        <option value="{{ $game->id }}" {{ old('game_id') == $game->id ? 'selected' : '' }}>
                            {{ $game->name }}
                        </option>
                        @endforeach
                    </select>
                    @error('game_id') <p class="text-red-400 text-sm mt-1">{{ $message }}</p> @enderror
                </div>

                <div class="bg-gray-900/50 border border-gray-700 rounded-lg p-4">
                    <h4 class="text-white font-medium mb-2">📋 {{ __('site.what_you_get') }}</h4>
                    <ul class="text-gray-400 text-sm space-y-1">
                        <li>✅ {{ __('site.all_maps_automatically_included') }}</li>
                        <li>✅ {{ __('site.choose_which_mod_directories_to_include') }}</li>
                        <li>✅ {{ __('site.upload_your_own_custom_pk3_files') }}</li>
                        <li>✅ {{ __('site.500_mb_storage_for_custom_files') }}</li>
                        <li>✅ {{ __('site.ready_to_use_server_config') }}</li>
                    </ul>
                </div>

                <button type="submit" class="w-full py-3 rounded-lg font-bold text-white text-lg" style="background:linear-gradient(to right,#f59e0b,#ea580c);">
                    🚀 {{ __('site.create_fast_download') }}
                </button>
            </div>
        </form>
    </div>
    @endif

    @if(session('error'))
    <div class="fixed bottom-4 right-4 bg-red-900/90 border border-red-700 text-red-300 px-6 py-3 rounded-xl shadow-lg" x-data x-init="setTimeout(() => $el.remove(), 3000)">{{ session('error') }}</div>
    @endif
</div>
</x-layouts.app>
