{{-- Hinweis auf einer älteren Version. Braucht $file und $versions --}}
@if($versions->isNotEmpty() && $versions->first()->id !== $file->id)
    <div class="mb-4 rounded-lg border border-amber-500 bg-gray-800 px-4 py-3 text-sm text-gray-300">
        {{ __('messages.version_older_hint') }}
        <a href="{{ route('files.show', $versions->first()) }}" class="text-amber-400 font-semibold hover:underline" style="overflow-wrap: anywhere;">{{ $versions->first()->display_title }} →</a>
    </div>
@endif
