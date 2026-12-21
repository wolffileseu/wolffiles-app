{{-- Test Server Sidebar Button (ET- und RtCW-MP-Maps, wenn ein passender Server existiert) --}}
@php
    $tsEnabled = false;
    $tsServerCount = 0;
    $tsDefaultMinutes = 20;
    // ET-Maps (Kategorie maps unter et) und RtCW-Multiplayer-Maps (rtcw-maps-mp unter rtcw)
    $tsGame = $file->testserverGame();

    try {
        $tsSettings = \App\Models\TestserverSetting::current();
        if ($tsSettings->feature_enabled && $tsSettings->public_visible) {
            $tsServerCount = $tsGame ? \App\Models\Testserver::public()->forGame($tsGame)->count() : 0;
            $tsEnabled = $tsServerCount > 0;
        }
        $tsDefaultMinutes = $tsSettings->default_session_minutes ?? 20;
    } catch (\Throwable $e) {
        $tsEnabled = false;
    }

@endphp

@if($tsGame && $tsEnabled)
    <div class="bg-gradient-to-br from-emerald-900/30 to-emerald-900/10
                rounded-lg border border-emerald-700/40 p-5">
        <div class="flex items-start gap-3 mb-3">
            <div class="w-10 h-10 rounded-lg bg-emerald-500/20 flex items-center justify-center flex-shrink-0">
                <span class="text-xl">🎮</span>
            </div>
            <div>
                <h3 class="font-bold text-white text-sm">
                    {{ __('testserver.sidebar_test_map_button') }}
                </h3>
                <p class="text-xs text-gray-400 mt-0.5">
                    {{ __('testserver.sidebar_test_map_hint', ['min' => $tsDefaultMinutes]) }}
                </p>
            </div>
        </div>

        <a href="{{ route('testserver.launch', ['map' => $file->slug]) }}"
           class="block w-full bg-emerald-600 hover:bg-emerald-500 text-white text-center
                  py-2.5 rounded-lg font-semibold text-sm transition-colors">
            🚀 {{ __('testserver.sidebar_test_map_button') }}
        </a>
    </div>
@endif
