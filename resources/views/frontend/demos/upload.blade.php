<x-layouts.app :title="__('site.upload_demo')">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <h1 class="text-3xl font-bold text-white mb-6">🎬 {{ __('site.upload_demo') }}</h1>

        @if($errors->any())
            <div class="bg-red-900/50 border border-red-700 text-red-300 rounded-lg p-4 mb-6">
                <ul class="list-disc list-inside text-sm">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('demos.store') }}" enctype="multipart/form-data" class="space-y-6">
            @csrf

            {{-- Basic Info --}}
            <div class="bg-gray-800 rounded-lg border border-gray-700 p-6 space-y-4">
                <h2 class="text-lg font-semibold text-white mb-2">{{ __('site.basic_info') }}</h2>

                <div>
                    <label class="block text-gray-300 text-sm font-medium mb-1">{{ __('messages.forum_thread_title') }} *</label>
                    <input type="text" name="title" value="{{ old('title') }}" required
                           placeholder="{{ __('site.e_g_fnatic_vs_idle_supply_sw') }}"
                           class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-2 text-sm">
                </div>

                <div>
                    <label class="block text-gray-300 text-sm font-medium mb-1">{{ __('messages.description') }}</label>
                    <textarea name="description" rows="4" placeholder="{{ __('site.add_details_about_the_demo') }}"
                              class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-2 text-sm">{{ old('description') }}</textarea>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-gray-300 text-sm font-medium mb-1">{{ __('messages.category') }} *</label>
                        <select name="category_id" required class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-2 text-sm">
                            <option value="">{{ __('site.select_category') }}</option>
                            @foreach($categories as $cat)
                                @if($cat->parent)
                                    <option value="{{ $cat->id }}" {{ old('category_id') == $cat->id ? 'selected' : '' }}>
                                        {{ $cat->parent->name }} → {{ $cat->name }}
                                    </option>
                                @else
                                    <option value="{{ $cat->id }}" {{ old('category_id') == $cat->id ? 'selected' : '' }}>
                                        {{ $cat->name }}
                                    </option>
                                @endif
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-gray-300 text-sm font-medium mb-1">{{ __('messages.cc_game_filter') }} *</label>
                        <select name="game" required class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-2 text-sm">
                            <option value="ET" {{ old('game', 'ET') == 'ET' ? 'selected' : '' }}>Enemy Territory</option>
                            <option value="RtCW" {{ old('game') == 'RtCW' ? 'selected' : '' }}>Return to Castle Wolfenstein</option>
                            <option value="Q3" {{ old('game') == 'Q3' ? 'selected' : '' }}>Quake 3 Arena</option>
                            <option value="ETQW" {{ old('game') == 'ETQW' ? 'selected' : '' }}>ET: Quake Wars</option>
                        </select>
                    </div>
                </div>
            </div>

            {{-- Game Details --}}
            <div class="bg-gray-800 rounded-lg border border-gray-700 p-6 space-y-4">
                <h2 class="text-lg font-semibold text-white mb-2">{{ __('site.game_details') }}</h2>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-gray-300 text-sm font-medium mb-1">{{ __('messages.map') }}</label>
                        <input type="text" name="map_name" value="{{ old('map_name') }}" placeholder="{{ __('site.e_g_supply') }}"
                               class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-gray-300 text-sm font-medium mb-1">{{ __('messages.forum_mod') }}</label>
                        <select name="mod_name" class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-2 text-sm">
                            <option value="">{{ __('site.select_mod') }}</option>
                            @foreach(['etpro' => 'ETPro', 'jaymod' => 'Jaymod', 'nitmod' => 'N!tmod', 'legacy' => 'ET: Legacy', 'silent' => 'Silent Mod', 'noquarter' => 'NoQuarter', 'shrub' => 'Shrub', 'etpub' => 'ETPub', 'etjump' => 'ETJump'] as $k => $v)
                                <option value="{{ $k }}" {{ old('mod_name') == $k ? 'selected' : '' }}>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-gray-300 text-sm font-medium mb-1">{{ __('site.gametype') }}</label>
                        <select name="gametype" class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-2 text-sm">
                            <option value="">{{ __('site.select') }}</option>
                            @foreach(['stopwatch' => 'Stopwatch', 'objective' => __('messages.map_type_objective'), 'lms' => __('messages.map_type_lms'), 'ctf' => 'CTF'] as $k => $v)
                                <option value="{{ $k }}" {{ old('gametype') == $k ? 'selected' : '' }}>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-gray-300 text-sm font-medium mb-1">{{ __('site.match_format') }}</label>
                        <select name="match_format" class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-2 text-sm">
                            <option value="">{{ __('site.select') }}</option>
                            @foreach(['6on6' => '6on6', '5on5' => '5on5', '3on3' => '3on3', '2on2' => '2on2', '1on1' => '1on1', 'public' => __('site.public')] as $k => $v)
                                <option value="{{ $k }}" {{ old('match_format') == $k ? 'selected' : '' }}>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            {{-- Match Info --}}
            <div class="bg-gray-800 rounded-lg border border-gray-700 p-6 space-y-4">
                <h2 class="text-lg font-semibold text-white mb-2">{{ __('site.match_info') }} <span class="text-gray-500 text-sm font-normal">{{ __('site.optional') }}</span></h2>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-gray-300 text-sm font-medium mb-1">{{ __('site.team_axis_team_1') }}</label>
                        <input type="text" name="team_axis" value="{{ old('team_axis') }}" placeholder="{{ __('site.e_g_fnatic') }}"
                               class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-gray-300 text-sm font-medium mb-1">{{ __('site.team_allies_team_2') }}</label>
                        <input type="text" name="team_allies" value="{{ old('team_allies') }}" placeholder="{{ __('site.e_g_idle') }}"
                               class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-gray-300 text-sm font-medium mb-1">{{ __('site.match_date') }}</label>
                        <input type="date" name="match_date" value="{{ old('match_date') }}"
                               class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-gray-300 text-sm font-medium mb-1">{{ __('site.recorded_by') }}</label>
                        <input type="text" name="recorder_name" value="{{ old('recorder_name') }}" placeholder="{{ __('site.player_name') }}"
                               class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-gray-300 text-sm font-medium mb-1">{{ __('site.source') }}</label>
                        <input type="text" name="match_source" value="{{ old('match_source') }}" placeholder="{{ __('site.e_g_gamestv_esl') }}"
                               class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-gray-300 text-sm font-medium mb-1">{{ __('site.source_url') }}</label>
                        <input type="url" name="match_source_url" value="{{ old('match_source_url') }}" placeholder="https://..."
                               class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-2 text-sm">
                    </div>
                </div>

                <div>
                    <label class="block text-gray-300 text-sm font-medium mb-1">{{ __('messages.hosting_server_name') }}</label>
                    <input type="text" name="server_name" value="{{ old('server_name') }}" placeholder="{{ __('site.e_g_fa_1_jaymod') }}"
                           class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-2 text-sm">
                </div>
            </div>

            {{-- File Upload --}}
            <div class="bg-gray-800 rounded-lg border border-gray-700 p-6 space-y-4">
                <h2 class="text-lg font-semibold text-white mb-2">{{ __('site.demo_file') }} *</h2>
                <x-multipart-uploader
                    name="file"
                    target="demos"
                    accept=".dm_84,.dm_83,.dm_82,.dm_60,.tv_84,.zip,.rar,.7z,.gz"
                    :label="__('site.demo_file')"
                    :required="true"
                />
                <p class="text-gray-500 text-xs mt-2">{{ __('site.accepted_dm_84_dm_83_dm_82_dm_60_tv_84_zip_rar') }}</p>

                <div>
                    <x-image-picker
                        name="screenshots"
                        :label="__('site.screenshots_optional')"
                        :maxFiles="10"
                    />
                </div>
            </div>

            {{-- Submit --}}
            <div class="flex justify-end space-x-4">
                <a href="{{ route('demos.index') }}" class="bg-gray-700 hover:bg-gray-600 text-gray-300 px-6 py-3 rounded-lg font-medium">{{ __('messages.cancel') }}</a>
                <button type="submit" class="bg-amber-600 hover:bg-amber-700 text-white px-8 py-3 rounded-lg font-bold text-lg">
                    {{ __('site.upload_demo') }}
                </button>
            </div>
        </form>
    </div>
</x-layouts.app>
