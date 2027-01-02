<x-layouts.app :title="__('site.upload_file')">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

        {{-- Desktop App Banner --}}
        <div class="mb-6 bg-gradient-to-r from-amber-900/40 to-amber-700/30 border border-amber-600/40 rounded-lg p-4 flex items-start sm:items-center gap-4 flex-col sm:flex-row">
            <div class="flex items-center gap-3 flex-1 min-w-0">
                <div class="flex-shrink-0 w-10 h-10 rounded-full bg-amber-500/20 flex items-center justify-center text-2xl">
                    🐺
                </div>
                <div class="min-w-0">
                    <p class="text-white font-semibold leading-tight">{{ __('upload.desktop_banner_title') }}</p>
                    <p class="text-gray-300 text-sm leading-snug">{{ __('upload.desktop_banner_text') }}</p>
                </div>
            </div>
            <button type="button" onclick="wfDesktopModalOpen()"
                    class="flex-shrink-0 bg-amber-500 hover:bg-amber-400 text-gray-900 font-semibold px-4 py-2 rounded-lg transition-colors whitespace-nowrap text-sm w-full sm:w-auto">
                {{ __('upload.desktop_banner_button') }}
            </button>
        </div>

        <h1 class="text-3xl font-bold text-white mb-2">{{ __('upload.page_heading') }}</h1>
        <p class="text-gray-400 mb-8">{{ __('upload.page_subtitle') }}</p>

        <form method="POST" action="{{ route('files.store') }}" enctype="multipart/form-data"
              x-data="{
                  similar: null,
                  asked: 0,
                  async look() {
                      const no = ++this.asked;
                      const f = this.$root.elements, q = new URLSearchParams({ title: f.title.value.trim(), category_id: f.category_id.value, game: f.game.value });
                      let hit = null;
                      if (q.get('title') && q.get('category_id')) {
                          try {
                              const r = await fetch(@js(route('files.similar')) + '?' + q, { headers: { Accept: 'application/json' } });
                              hit = r.ok ? await r.json() : null;
                          } catch (e) {}
                      }
                      if (no !== this.asked || (hit?.id && hit.id === this.similar?.id)) return;
                      this.similar = null; // andere Map: der Haken gilt nicht weiter
                      await this.$nextTick();
                      if (no === this.asked && hit?.id) this.similar = hit;
                  }
              }" x-init="look()" x-on:change="if (['title', 'category_id', 'game'].includes($event.target.name)) look()"
              class="bg-gray-800 rounded-lg border border-gray-700 p-8 space-y-6">
            @csrf

            <div>
                <label class="block text-sm font-medium text-gray-300 mb-2">{{ __('messages.forum_thread_title') }} *</label>
                <input type="text" name="title" value="{{ old('title') }}" required
                       class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-3 focus:ring-amber-500 focus:border-amber-500">
                @error('title') <p class="text-red-400 text-sm mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-300 mb-2">{{ __('messages.description') }}</label>
                <textarea name="description" rows="5"
                          class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-3 focus:ring-amber-500 focus:border-amber-500">{{ old('description') }}</textarea>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-medium text-gray-300 mb-2">{{ __('messages.category') }} *</label>
                    <select name="category_id" required class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-3">
                        <option value="">{{ __('site.select_category') }}</option>
                        @foreach($categories->groupBy(fn ($c) => $c->parent?->name ?? $c->name) as $group => $cats)
                            <optgroup label="{{ $group }}">
                                @foreach($cats as $cat)
                                    <option value="{{ $cat->id }}" {{ old('category_id') == $cat->id ? 'selected' : '' }}>
                                        {{ $cat->parent ? $cat->name : '— ' . $cat->name }}
                                    </option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-300 mb-2">{{ __('messages.cc_game_filter') }}</label>
                    <select name="game" class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-3">
                        <option value="">{{ __('site.auto_detect') }}</option>
                        <option value="ET" {{ old('game') == 'ET' ? 'selected' : '' }}>Enemy Territory</option>
                        <option value="RtCW" {{ old('game') == 'RtCW' ? 'selected' : '' }}>RtCW</option>
                        <option value="ET Quake Wars" {{ old('game') == 'ET Quake Wars' ? 'selected' : '' }}>ET Quake Wars</option>
                        <option value="Wolf Classic" {{ old('game') == 'Wolf Classic' ? 'selected' : '' }}>Wolf Classic</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-medium text-gray-300 mb-2">{{ __('messages.version') }}</label>
                    <input type="text" name="version" value="{{ old('version') }}" placeholder="{{ __('site.e_g_1_0_final_beta2') }}"
                           class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-3">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-300 mb-2">{{ __('site.original_author') }}</label>
                    <input type="text" name="original_author" value="{{ old('original_author') }}" placeholder="{{ __('site.map_mod_creator') }}"
                           class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-3">
                </div>
            </div>

            {{-- Gibt es die Map schon? Nur ein Hinweis für den Admin --}}
            <template x-if="similar">
                <label class="flex items-start gap-3 bg-amber-900/20 border border-amber-600/40 rounded-lg p-4 cursor-pointer">
                    <input type="checkbox" name="version_of" :value="similar.id" class="mt-1 rounded bg-gray-700 border-gray-600 text-amber-500 focus:ring-amber-500">
                    <span class="min-w-0 break-words">
                        <span class="block text-white font-medium">{{ __('upload.version_question') }}
                            <a :href="similar.url" target="_blank" rel="noopener" class="text-amber-400 hover:underline" x-text="similar.title"></a></span>
                        <span class="block text-gray-400 text-sm">{{ __('upload.version_hint') }}</span>
                    </span>
                </label>
            </template>

            {{-- Tags Section --}}
            <div x-data="{
                selectedTags: {{ json_encode(old('tags', [])) }},
                customTag: '',
                predefinedTags: [
                    { group: @js(__('site.map_type')), tags: ['Objective', 'Frag', 'Trickjump', 'Deathmatch', 'CTF', 'Last Man Standing', 'Single Player'] },
                    { group: @js(__('site.style')), tags: ['Sniper', 'Panzer', 'Rifle', 'SMG', 'CQB', 'Vehicle', 'Indoor', 'Outdoor'] },
                    { group: @js(__('messages.file_size')), tags: ['Small (2-6)', 'Medium (6-12)', 'Large (12-24)', 'XL (24+)'] },
                    { group: @js(__('site.theme')), tags: ['WW2', 'Desert', 'Snow', 'Urban', 'Forest', 'Beach', 'Night', 'Custom'] },
                    { group: @js(__('site.quality')), tags: ['Final', 'Beta', 'Alpha', 'Fun Map', 'Competitive', 'Tournament'] },
                ],
                toggleTag(tag) {
                    const idx = this.selectedTags.indexOf(tag);
                    if (idx > -1) {
                        this.selectedTags.splice(idx, 1);
                    } else {
                        this.selectedTags.push(tag);
                    }
                },
                addCustomTag() {
                    const tag = this.customTag.trim();
                    if (tag && !this.selectedTags.includes(tag)) {
                        this.selectedTags.push(tag);
                    }
                    this.customTag = '';
                },
                removeTag(tag) {
                    this.selectedTags = this.selectedTags.filter(t => t !== tag);
                }
            }">
                <label class="block text-sm font-medium text-gray-300 mb-2">{{ __('site.tags') }}</label>
                <p class="text-gray-500 text-sm mb-3">{{ __('site.select_tags_that_describe_this_file_this_helps') }}</p>

                {{-- Selected Tags Display --}}
                <div class="flex flex-wrap gap-2 mb-4 min-h-[2rem]" x-show="selectedTags.length > 0">
                    <template x-for="tag in selectedTags" :key="tag">
                        <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-sm font-medium bg-amber-600/20 text-amber-400 border border-amber-600/30">
                            <span x-text="tag"></span>
                            <button type="button" @click="removeTag(tag)" class="hover:text-red-400 transition-colors">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                        </span>
                    </template>
                </div>

                {{-- Hidden inputs for form submission --}}
                <template x-for="tag in selectedTags" :key="'input-' + tag">
                    <input type="hidden" name="tags[]" :value="tag">
                </template>

                {{-- Predefined Tag Groups --}}
                <div class="space-y-3 mb-4">
                    <template x-for="group in predefinedTags" :key="group.group">
                        <div>
                            <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider" x-text="group.group"></span>
                            <div class="flex flex-wrap gap-2 mt-1">
                                <template x-for="tag in group.tags" :key="tag">
                                    <button type="button"
                                            @click="toggleTag(tag)"
                                            :class="selectedTags.includes(tag)
                                                ? 'bg-amber-600 text-white border-amber-500'
                                                : 'bg-gray-700 text-gray-300 border-gray-600 hover:border-amber-500 hover:text-amber-400'"
                                            class="px-3 py-1 rounded-full text-sm border transition-all duration-150">
                                        <span x-text="tag"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>

                {{-- Custom Tag Input --}}
                <div class="flex gap-2">
                    <input type="text" x-model="customTag"
                           @keydown.enter.prevent="addCustomTag()"
                           placeholder="{{ __('site.add_custom_tag') }}"
                           class="flex-1 bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-2 text-sm focus:ring-amber-500 focus:border-amber-500">
                    <button type="button" @click="addCustomTag()"
                            class="px-4 py-2 bg-gray-600 hover:bg-gray-500 text-white rounded-lg text-sm transition-colors">
                        {{ __('site.add') }}
                    </button>
                </div>
            </div>

            <div>
                <x-multipart-uploader
                    name="file"
                    target="files"
                    accept=".pk3,.zip,.rar,.7z,.lua,.cfg,.txt,application/zip,application/x-zip-compressed,application/vnd.rar,application/x-rar-compressed,application/x-rar,application/x-7z-compressed,text/plain,application/octet-stream"
                    :label="__('site.file')"
                    :required="true"
                />
                <p class="text-gray-500 text-sm mt-2">{{ __('site.supported_pk3_zip_rar_7z_lua_cfg_txt_uploaded') }}</p>
                @error('file_s3_key') <p class="text-red-400 text-sm mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <x-image-picker
                    name="screenshots"
                    :label="__('site.screenshots_optional_max_10')"
                    :maxFiles="10"
                    :helpText="__('site.images_from_archive')"
                />
            </div>

            <div class="bg-gray-750 rounded-lg p-4 border border-gray-600">
                <p class="text-gray-400 text-sm">
                    ℹ️ {{ __('site.after_uploading_our_team_will_review_your_file') }}
                </p>
            </div>

            <button type="submit" class="w-full bg-amber-600 hover:bg-amber-700 text-white py-4 rounded-lg font-bold text-lg transition-colors">
                {{ __('site.upload_file') }}
            </button>
        </form>
    </div>

        {{-- Desktop App Modal --}}
        <div id="wf-desktop-modal"
             class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 backdrop-blur-sm"
             onclick="if(event.target===this)wfDesktopModalClose()">
            <div class="bg-gray-800 border border-gray-700 rounded-xl max-w-lg w-full max-h-[90vh] overflow-y-auto shadow-2xl">

                {{-- Header --}}
                <div class="flex items-start justify-between p-6 border-b border-gray-700">
                    <h2 class="text-xl font-bold text-white pr-4">{{ __('upload.desktop_modal_title') }}</h2>
                    <button type="button" onclick="wfDesktopModalClose()"
                            class="flex-shrink-0 text-gray-400 hover:text-white transition-colors -mt-1 -mr-1 p-1"
                            aria-label="{{ __('site.close') }}">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                {{-- Content --}}
                <div class="p-6 space-y-4">
                    <p class="text-gray-300">{{ __('upload.desktop_modal_intro') }}</p>

                    <ul class="space-y-2 text-gray-200">
                        <li class="flex items-start gap-2">
                            <span class="text-amber-400 flex-shrink-0">▸</span>
                            <span>{{ __('upload.desktop_modal_feature1') }}</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="text-amber-400 flex-shrink-0">▸</span>
                            <span>{{ __('upload.desktop_modal_feature2') }}</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="text-amber-400 flex-shrink-0">▸</span>
                            <span>{{ __('upload.desktop_modal_feature3') }}</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="text-amber-400 flex-shrink-0">▸</span>
                            <span>{{ __('upload.desktop_modal_feature4') }}</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="text-amber-400 flex-shrink-0">▸</span>
                            <span>{{ __('upload.desktop_modal_feature5') }}</span>
                        </li>
                    </ul>

                    <div class="bg-gray-900/60 rounded-lg p-3 text-sm text-gray-400">
                        <strong class="text-gray-300">⚙️</strong> {{ __('upload.desktop_modal_requirements') }}
                    </div>

                    <p class="text-xs text-gray-500 italic">{{ __('upload.desktop_modal_note') }}</p>
                </div>

                {{-- Actions --}}
                <div class="flex flex-col sm:flex-row gap-3 p-6 border-t border-gray-700 bg-gray-800/50">
                    <a href="https://github.com/wolffileseu/wolffiles-uploader/releases/latest"
                       target="_blank" rel="noopener noreferrer"
                       class="flex-1 bg-amber-500 hover:bg-amber-400 text-gray-900 font-semibold px-4 py-3 rounded-lg transition-colors text-center inline-flex items-center justify-center gap-2">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                        </svg>
                        {{ __('upload.desktop_modal_download') }}
                    </a>
                    <button type="button" onclick="wfDesktopModalClose()"
                            class="sm:flex-shrink-0 bg-gray-700 hover:bg-gray-600 text-white font-medium px-4 py-3 rounded-lg transition-colors">
                        {{ __('upload.desktop_modal_close') }}
                    </button>
                </div>
            </div>
        </div>


    <script>
        function wfDesktopModalOpen() {
            const m = document.getElementById('wf-desktop-modal');
            if (m) m.classList.remove('hidden');
        }
        function wfDesktopModalClose() {
            const m = document.getElementById('wf-desktop-modal');
            if (m) m.classList.add('hidden');
        }
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') wfDesktopModalClose();
        });
    </script>
</x-layouts.app>
