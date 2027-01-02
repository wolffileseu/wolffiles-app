@php
    $state = \App\Support\FileReview::virusState($file);
    $color = ['clean' => '16,185,129', 'found' => '244,63,94', 'error' => '249,115,22', 'open' => '249,115,22'][$state];
    $threat = $state === 'found' ? trim(\Illuminate\Support\Str::after((string) $file->virus_scan_result, ':')) : '';
@endphp
<div data-virus-state="{{ $state }}" style="border-left:4px solid rgb({{ $color }});background:rgba({{ $color }},.12);border-radius:.5rem;padding:.6rem .9rem;font-size:.875rem;line-height:1.45">
    <strong>{{ __('review.virus') }}: {{ __('review.virus_'.$state) }}</strong>@if ($threat) ({{ $threat }})@endif
    <div style="opacity:.85">{{ __('review.virus_'.$state.'_do') }}</div>
</div>
