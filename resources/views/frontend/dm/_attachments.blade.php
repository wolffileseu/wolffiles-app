{{-- Anhänge einer Nachricht. Jeder Zustand hat eigenes Zeichen, eigene Farbe und eigenen Text. --}}
@php
    $look = [
        'clean' => ['✔', 'text-green-400', 'border-gray-700'],
        'waiting' => ['⏳', 'text-sky-300', 'border-sky-800'],
        'unchecked' => ['⚠', 'text-amber-300', 'border-amber-700'],
        'infected' => ['⛔', 'text-red-400', 'border-red-700'],
    ];
@endphp
<ul class="mt-3 grid gap-2 sm:grid-cols-2">
    @foreach($attachments as $file)
        @continue($file->isPurged())
        @php([$icon, $color, $border] = $look[$file->state()])
        <li class="min-w-0 rounded-lg border {{ $border }} bg-gray-900/40 p-3">
            @if($file->hasPreview())
                <a href="{{ route('dm.files.preview', $file) }}" target="_blank" rel="noopener" class="block mb-2">
                    <img src="{{ route('dm.files.preview', $file) }}" alt="{{ $file->original_filename }}" loading="lazy" decoding="async"
                         width="{{ $file->width }}" height="{{ $file->height }}" class="w-full h-40 object-contain rounded bg-gray-900">
                </a>
            @endif
            <p class="text-sm text-gray-100 break-words" style="overflow-wrap:anywhere">{{ $file->original_filename }}</p>
            <p class="text-xs mt-1 {{ $color }}"><span aria-hidden="true">{{ $icon }}</span> {{ __('messages.dm_file_' . $file->state()) }}</p>
            <div class="flex items-center justify-between gap-3 mt-2 text-xs text-gray-400">
                <span>{{ $file->sizeForHumans() }}</span>
                @if($file->downloadableBy(auth()->id()))
                    <a href="{{ route('dm.files.download', $file) }}" rel="nofollow" aria-label="{{ __('messages.dm_file_download') }}: {{ $file->original_filename }}" class="text-amber-400 hover:text-amber-300 font-medium">⬇ {{ __('messages.dm_file_download') }}</a>
                @endif
            </div>
        </li>
    @endforeach
</ul>
