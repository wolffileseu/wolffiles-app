<x-layouts.app :title="__('upload.readme_title')">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8"
         x-data="{ sel: @js((string) $selected), files: @js(array_map(fn ($c) => ['content' => $c['content'], 'truncated' => $c['truncated']], $candidates)) }">

        @if($afterUpload)
            <div class="flex items-center gap-3 text-sm text-gray-400 mb-4">
                <span class="flex items-center gap-2"><span class="w-6 h-6 rounded-full bg-green-600 text-white flex items-center justify-center text-xs">✓</span>{{ __('upload.readme_step_upload') }}</span>
                <span class="text-gray-600">→</span>
                <span class="flex items-center gap-2 text-amber-400 font-semibold"><span class="w-6 h-6 rounded-full bg-amber-500 text-gray-900 flex items-center justify-center text-xs">2</span>{{ __('upload.readme_step_choose') }}</span>
            </div>
        @endif

        <h1 class="text-2xl font-bold text-white mb-1">{{ __('upload.readme_title') }}</h1>
        <p class="text-gray-400 mb-6">
            <span class="text-gray-200 font-medium">{{ $file->title }}</span> · {{ $file->file_name }}
        </p>

        @if($tooLarge)
            <div class="bg-gray-800 border border-gray-700 rounded-lg p-6 text-gray-300">{{ __('upload.readme_too_large') }}</div>
        @elseif(empty($candidates))
            <div class="bg-gray-800 border border-gray-700 rounded-lg p-6 text-gray-300">{{ __('upload.readme_none_found') }}</div>
            <a href="{{ route('files.show', $file) }}" class="inline-block mt-4 text-amber-400 hover:text-amber-300">← {{ $file->title }}</a>
        @else
            <p class="text-gray-300 mb-4">{{ __('upload.readme_intro', ['count' => count($candidates)]) }}</p>

            <form method="POST" action="{{ route('files.readme.update', $file) }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="after_upload" value="{{ $afterUpload ? 1 : 0 }}">

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    {{-- Liste --}}
                    <div class="bg-gray-800 border border-gray-700 rounded-lg divide-y divide-gray-700 max-h-[32rem] overflow-y-auto">
                        @foreach($candidates as $i => $c)
                            <label class="flex items-start gap-3 p-3 cursor-pointer hover:bg-gray-700/50"
                                   :class="sel === '{{ $i }}' ? 'bg-amber-500/10' : ''">
                                <input type="radio" name="readme" value="{{ $i }}" x-model="sel" class="mt-1 text-amber-500 focus:ring-amber-500 bg-gray-900 border-gray-600">
                                <span class="min-w-0">
                                    <span class="block text-sm text-gray-100 font-mono break-all">{{ $c['path'] }}</span>
                                    <span class="block text-xs text-gray-500">
                                        {{ number_format($c['size'] / 1024, 1) }} KB
                                        @if($i === 0)
                                            · <span class="text-amber-400">{{ __('upload.readme_suggested') }}</span>
                                        @endif
                                    </span>
                                </span>
                            </label>
                        @endforeach
                        <label class="flex items-start gap-3 p-3 cursor-pointer hover:bg-gray-700/50" :class="sel === 'none' ? 'bg-amber-500/10' : ''">
                            <input type="radio" name="readme" value="none" x-model="sel" class="mt-1 text-amber-500 focus:ring-amber-500 bg-gray-900 border-gray-600">
                            <span class="text-sm text-gray-300">{{ __('upload.readme_no_readme') }}</span>
                        </label>
                    </div>

                    {{-- Vorschau --}}
                    <div class="lg:col-span-2 bg-gray-800 border border-gray-700 rounded-lg p-4">
                        <h2 class="text-sm font-semibold text-amber-400 mb-3">{{ __('upload.readme_preview') }}</h2>
                        <template x-if="sel !== 'none' && files[sel]">
                            <div>
                                <pre class="text-gray-300 text-sm whitespace-pre-wrap font-mono max-h-[28rem] overflow-y-auto" x-text="files[sel].content"></pre>
                                <p x-show="files[sel].truncated" class="text-xs text-gray-500 mt-2">{{ __('upload.readme_truncated') }}</p>
                            </div>
                        </template>
                        <p x-show="sel === 'none'" class="text-gray-500 text-sm">{{ __('upload.readme_no_readme_hint') }}</p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-4 mt-6">
                    <button type="submit" class="bg-amber-600 hover:bg-amber-700 text-white px-6 py-3 rounded-lg font-bold transition-colors">
                        {{ $afterUpload ? __('upload.readme_save_continue') : __('upload.readme_save') }}
                    </button>
                    @unless($afterUpload)
                        <a href="{{ route('files.show', $file) }}" class="text-gray-400 hover:text-white">{{ __('upload.readme_cancel') }}</a>
                    @endunless
                </div>
            </form>
        @endif
    </div>
</x-layouts.app>
