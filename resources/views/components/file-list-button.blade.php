@props(['file'])
{{-- Öffnet das Fenster „Zu einer Liste“ (components.file-list-dialog) --}}
@auth
    <button type="button" data-add-to-list="{{ $file->id }}" data-title="{{ $file->display_title }}" aria-haspopup="dialog"
            aria-label="{{ __('lists.add_file', ['file' => $file->display_title]) }}" title="{{ __('lists.add_to') }}" {{ $attributes }}>
        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h12M4 12h8M4 18h8m6-7v8m-4-4h8"/></svg>
        {{ $slot }}
    </button>
@endauth
