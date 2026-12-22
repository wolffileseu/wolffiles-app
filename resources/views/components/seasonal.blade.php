@php($season = \App\Support\Seasons::active())
@if ($season)
    <div id="wf-season" data-effect="{{ $season['effect'] }}" data-key="{{ $season['key'] }}{{ now()->year }}"
         data-message="{{ $season['message'] }}" data-off="{{ __('seasonal.off') }}" data-on="{{ __('seasonal.on') }}" hidden></div>
    <script src="{{ asset('js/seasonal.js') }}?v={{ filemtime(public_path('js/seasonal.js')) }}" defer></script>
@endif
