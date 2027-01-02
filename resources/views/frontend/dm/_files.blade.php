{{-- Dateien anhängen, innerhalb von x-data="dmForm(...)". Ohne JavaScript bleibt das normale Dateifeld sichtbar. --}}
@use('App\Services\Pm\PmAttachmentService')
@use('Illuminate\Support\Number')
<div class="mt-3 rounded-lg border border-dashed p-3 transition-colors" :class="dragging ? 'border-amber-500 bg-amber-500/10' : 'border-gray-600'">
    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
        <button type="button" x-cloak x-ref="add" @click="$refs.files.click()" :disabled="progress !== null"
                class="inline-flex items-center gap-2 bg-gray-700 hover:bg-gray-600 disabled:opacity-50 text-white px-3 py-1.5 rounded-lg text-sm transition-colors">
            <span aria-hidden="true">📎</span> {{ __('messages.dm_files_add') }}
        </button>
        <label for="dm-files" class="text-sm text-gray-300" x-init="$el.hidden = true">{{ __('messages.dm_files') }}</label>
        <input type="file" id="dm-files" name="files[]" multiple x-ref="files" x-init="$el.hidden = true" @change="add($event.target.files)"
               accept="{{ collect($upload['types'])->map(fn ($type) => '.' . $type)->implode(',') }}"
               class="max-w-full text-sm text-gray-300">
        <span x-cloak class="hidden sm:inline text-xs text-gray-400">{{ __('messages.dm_files_drop') }}</span>
    </div>

    <p class="sr-only" role="status" x-text="announce()"></p>

    <ul x-cloak x-show="files.length" class="mt-3 space-y-1">
        <template x-for="(file, index) in files" :key="index">
            <li class="flex items-center gap-3 bg-gray-700/60 rounded px-3 py-1.5 text-sm">
                <span class="min-w-0 flex-1 truncate text-gray-200" x-text="file.name" :title="file.name"></span>
                <span class="flex-shrink-0 text-xs text-gray-400" x-text="size(file.size)"></span>
                <button type="button" @click="remove(index)" x-show="progress === null" :aria-label="removeText(file)" :title="removeText(file)"
                        class="flex-shrink-0 w-7 h-7 rounded text-gray-400 hover:text-red-400 hover:bg-gray-700">&#10005;</button>
            </li>
        </template>
    </ul>

    <div x-cloak x-show="progress !== null" class="mt-3">
        <div class="flex items-center justify-between gap-3 text-xs text-gray-300 mb-1">
            <span x-text="progress === null ? '' : progressText()"></span>
            <button type="button" x-show="progress < 100" @click="xhr && xhr.abort()" class="text-red-400 hover:text-red-300">{{ __('messages.cancel') }}</button>
        </div>
        <div class="h-2 rounded-full bg-gray-700 overflow-hidden" role="progressbar" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="progress ?? 0" aria-label="{{ __('messages.dm_files') }}">
            <div class="h-full bg-amber-500 transition-all" :style="`width:${progress ?? 0}%`"></div>
        </div>
    </div>

    <ul x-cloak x-show="errors.length" role="alert" class="mt-3 bg-red-900/50 border border-red-700 rounded p-2 text-red-300 text-sm space-y-1 break-words">
        <template x-for="(error, index) in errors" :key="index"><li x-text="error"></li></template>
    </ul>

    <p class="mt-3 text-xs text-amber-300/90">&#9203; {{ __('messages.dm_files_retention', ['days' => config('pm.retention_body_days', 180)]) }}</p>
    <p class="mt-1 text-xs text-gray-400">
        {{ __('messages.dm_files_limits', ['count' => $upload['maxFiles'], 'size' => PmAttachmentService::megabytes('max_attachment_size_mb'), 'total' => PmAttachmentService::megabytes('max_attachments_total_mb')]) }}
        {{ __('messages.dm_files_used', ['used' => Number::fileSize($usedBytes, maxPrecision: 1), 'max' => PmAttachmentService::megabytes('attachment_storage_user_mb')]) }}
    </p>
    <details class="mt-1 text-xs text-gray-400">
        <summary class="cursor-pointer hover:text-gray-300">{{ __('messages.dm_files_types') }}</summary>
        <p class="mt-1 break-words">{{ implode(', ', $upload['types']) }}</p>
    </details>
</div>
