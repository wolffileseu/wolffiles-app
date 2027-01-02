<x-layouts.app :title="__('review.replace_title')">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <a href="{{ $backUrl }}" class="text-amber-400 hover:text-amber-300 text-sm">&larr; {{ __('review.replace_back') }}</a>

        <h1 class="text-2xl font-bold text-white mt-3">{{ __('review.replace_title') }}</h1>
        <p class="text-gray-400 mt-1">
            <strong class="text-gray-200">{{ $file->title }}</strong> (#{{ $file->id }})
        </p>

        <div class="mt-4 bg-gray-800 border border-gray-700 rounded-lg p-4 text-sm text-gray-300">
            <div>{{ __('review.replace_current') }}: <span class="font-mono text-white">{{ $file->file_name }}</span>
                ({{ $file->file_size ? number_format($file->file_size / 1048576, 2, ',', '.') . ' MB' : '–' }})</div>
            @if($file->version)<div>Version: {{ $file->version }}</div>@endif
            <p class="mt-2 text-gray-400">
                {{ __('review.replace_info') }}
            </p>
        </div>

        @if($errors->any())
            <div class="mt-4 bg-red-900/40 border border-red-700 rounded-lg p-3 text-red-300 text-sm">
                @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('admin.file-replace.store', $file) }}" class="mt-6 space-y-5" id="replace-form">
            @csrf

            <x-multipart-uploader
                name="file"
                target="files"
                accept=".pk3,.zip,.rar,.7z,.lua,.cfg,.txt,application/zip,application/x-zip-compressed,application/vnd.rar,application/x-rar-compressed,application/x-rar,application/x-7z-compressed,text/plain,application/octet-stream"
                :label="__('review.replace_new')"
                :required="true"
            />

            <div class="grid sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-300 mb-1" for="version">{{ __('review.replace_version') }}</label>
                    <input type="text" name="version" id="version" maxlength="50" value="{{ old('version') }}"
                           placeholder="{{ $file->version ?: '1.1' }}"
                           class="w-full bg-gray-700 border border-gray-600 rounded-lg px-3 py-2 text-white">
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-300 mb-1" for="changelog">{{ __('review.replace_changelog') }}</label>
                <textarea name="changelog" id="changelog" rows="3" maxlength="5000"
                          class="w-full bg-gray-700 border border-gray-600 rounded-lg px-3 py-2 text-white">{{ old('changelog') }}</textarea>
            </div>

            <label class="flex items-start gap-2 text-gray-300">
                <input type="hidden" name="keep_old" value="0">
                <input type="checkbox" name="keep_old" value="1" class="mt-1" @checked(old('keep_old', '1') === '1')>
                <span>{{ __('review.replace_keep') }} <span class="text-gray-500">{{ __('review.replace_keep_else') }}</span></span>
            </label>

            <label class="flex items-start gap-2 text-gray-300">
                <input type="hidden" name="with_images" value="0">
                <input type="checkbox" name="with_images" value="1" class="mt-1" @checked(old('with_images') === '1')>
                <span>{{ __('review.replace_images') }}</span>
            </label>

            <button type="submit" id="replace-submit"
                    class="bg-amber-600 hover:bg-amber-500 text-white font-semibold px-6 py-2 rounded-lg disabled:opacity-50">
                {{ __('review.replace_title') }}
            </button>
        </form>
    </div>

    <script>
        document.getElementById('replace-form').addEventListener('submit', function (e) {
            const key = this.querySelector('input[name="file_s3_key"]');
            if (!key || !key.value) {
                e.preventDefault();
                alert(@js(__('review.replace_wait')));
                return;
            }
            document.getElementById('replace-submit').disabled = true;
        });
    </script>
</x-layouts.app>
