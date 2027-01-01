@props(['file'])
@if($threat = $file->virusThreat())
    <div role="alert" {{ $attributes->merge(['class' => 'bg-red-900/40 border border-red-600 rounded-lg px-4 py-3']) }}>
        <div class="text-red-300 font-bold">⚠️ {{ __('messages.virus_warning_title') }}</div>
        <div class="text-red-100 text-sm mt-1" style="overflow-wrap: anywhere;">{{ __('messages.virus_warning_text', ['threat' => $threat]) }}</div>
    </div>
@endif
