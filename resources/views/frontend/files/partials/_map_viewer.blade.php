@php $mapTitle = $file->map_name ?: basename((string) $file->bsp_path, '.bsp'); @endphp
{{-- 3D-Ansicht der Map: Knopf auf der Seite, Fenster am Ende des body. Ablauf in public/js/bsp-viewer/viewer.js --}}
@php
    $asset = fn (string $name) => "/js/bsp-viewer/{$name}?v=".@filemtime(public_path("js/bsp-viewer/{$name}"));
    $viewer = [
        'bsp' => "/bsp-proxy/{$file->id}",
        'shaders' => "/bsp-shaders/{$file->id}",
        'textures' => "/tex-proxy/{$file->id}",
        'fallbackShaders' => App\Services\GameAssetMapper::fallbackShaderUrls($file->game),
        'text' => [
            'on' => __('site.state_on'),
            'off' => __('site.state_off'),
            'up' => __('site.fly_up'),
            'down' => __('site.fly_down'),
            'jump' => __('site.map3d_jump'),
            'crouch' => __('site.map3d_crouch'),
            'start' => __('site.initializing_webgl'),
            'download' => __('site.map3d_downloading'),
            'build' => __('site.map3d_building'),
            'finish' => __('site.map3d_finishing'),
            'error_load' => __('site.map3d_error_load'),
            'error_format' => __('site.map3d_error_format'),
            'error_memory' => __('site.map3d_error_memory'),
            'error_webgl' => __('site.webgl_not_supported'),
        ],
    ];
@endphp

<div class="mb-6">
    <button type="button" id="bsp-open" onclick="openBspViewer()"
            class="group flex items-center space-x-3 w-full bg-gradient-to-r from-gray-800 to-gray-800/80 hover:from-amber-900/30 hover:to-gray-800 border border-gray-700 hover:border-amber-600/50 rounded-lg px-5 py-4 transition-all duration-300">
        <div class="w-10 h-10 bg-amber-500/15 group-hover:bg-amber-500/25 rounded-lg flex items-center justify-center transition-colors">
            <svg class="w-5 h-5 text-amber-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/>
                <path d="M3.27 6.96L12 12.01l8.73-5.05M12 22.08V12"/>
            </svg>
        </div>
        <div class="text-left flex-1 min-w-0">
            <div class="text-amber-400 font-semibold text-sm group-hover:text-amber-300 transition-colors">
                {{ __('site.interactive_3d_map_preview') }}
            </div>
            <div class="text-gray-500 text-xs mt-0.5" style="overflow-wrap:anywhere">
                <span class="bsp-for-mouse">{{ __('site.map_wasd_to_move_mouse_to_look', ['map' => $mapTitle]) }}</span>
                <span class="bsp-for-touch">{{ __('site.map3d_touch_subtitle', ['map' => $mapTitle]) }}</span>
            </div>
        </div>
        <div class="text-gray-600 group-hover:text-amber-400/60 transition-colors">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"/>
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
        </div>
    </button>
</div>
<link rel="stylesheet" href="{{ $asset('viewer.css') }}">

@push('scripts')
    <div id="bsp-viewer" role="dialog" aria-modal="true" aria-label="{{ __('site.interactive_3d_map_preview') }}: {{ $mapTitle }}" tabindex="-1" hidden>
        {{-- Zeichenfläche: Maus, linker und rechter Daumen --}}
        <div id="bsp-stage">
            <div id="bsp-click">
                <div class="bsp-click-icon" aria-hidden="true">🎮</div>
                <div class="bsp-strong">{{ __('site.map3d_click_to_look') }}</div>
                <div class="bsp-dim">{{ __('site.map3d_esc_releases') }}</div>
            </div>
            <svg id="bsp-crosshair" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="rgba(255,191,0,0.7)" stroke-width="1.5" aria-hidden="true">
                <circle cx="12" cy="12" r="2"/><path d="M12 4v5M12 15v5M4 12h5M15 12h5"/>
            </svg>
            <div id="bsp-joy" aria-hidden="true"><div id="bsp-joy-stick"></div></div>
        </div>

        {{-- Anzeigen am Computer --}}
        <div id="bsp-help">
            <div class="bsp-strong">{{ __('site.controls') }}</div>
            <div><kbd>W A S D</kbd> — {{ __('site.move') }}</div>
            <div><kbd>{{ __('site.map3d_key_mouse') }}</kbd> — {{ __('site.look_around') }}</div>
            <div class="bsp-when-flying"><kbd>{{ __('site.map3d_key_space') }}</kbd> — {{ __('site.fly_up') }} · <kbd>C</kbd> — {{ __('site.fly_down') }}</div>
            <div class="bsp-when-walking"><kbd>{{ __('site.map3d_key_space') }}</kbd> — {{ __('site.map3d_jump') }} · <kbd>C</kbd> — {{ __('site.map3d_crouch') }}</div>
            <div><kbd>Shift</kbd> — {{ __('site.sprint') }}<span class="bsp-when-flying"> · <kbd>{{ __('site.map3d_key_scroll') }}</kbd> — {{ __('site.speed') }}</span></div>
            <div><kbd>V</kbd> — {{ __('site.map3d_walk_or_fly') }}</div>
            <div><kbd>ESC</kbd> — {{ __('site.release') }} · <kbd>+/-</kbd> {{ __('site.draw_distance_short') }}</div>
        </div>
        <div id="bsp-info">
            <div class="bsp-info-noclip">Noclip: <span data-bsp="noclip"></span></div>
            <div class="bsp-info-far">{{ __('site.draw_distance_short') }}: <span data-bsp="far"></span></div>
            <div>{{ __('site.speed') }}: <span data-bsp="speed"></span></div>
        </div>
        <div id="bsp-brand">{{ __('site.powered_by') }} <b>WOLFFILES.EU</b></div>

        {{-- Ausdauer: nur beim Laufen und nur, solange sie nicht voll ist --}}
        <div id="bsp-stamina" aria-hidden="true" hidden><div></div></div>

        {{-- Knöpfe für den Daumen --}}
        <div id="bsp-pad">
            <button type="button" id="bsp-sprint" aria-label="{{ __('site.sprint') }}" aria-pressed="false">
                <svg viewBox="0 0 24 24"><path d="M5 5l7 7-7 7M12 5l7 7-7 7"/></svg>
            </button>
            <div>
                <button type="button" id="bsp-up" aria-label="{{ __('site.fly_up') }}"><svg viewBox="0 0 24 24"><path d="M5 15l7-7 7 7"/></svg></button>
                <button type="button" id="bsp-down" aria-label="{{ __('site.fly_down') }}"><svg viewBox="0 0 24 24"><path d="M5 9l7 7 7-7"/></svg></button>
            </div>
        </div>

        {{-- Laden und Fehler --}}
        <div id="bsp-loading" class="bsp-center" role="status">
            <svg class="bsp-spin" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16zM3.27 6.96L12 12.01l8.73-5.05M12 22.08V12"/></svg>
            <div class="bsp-white">{{ __('site.loading_map_bsp', ['map' => $mapTitle]) }}</div>
            <div class="bsp-bar"><div id="bsp-progress-bar"></div></div>
            <div id="bsp-progress-text" class="bsp-dim"></div>
        </div>
        <div id="bsp-error" class="bsp-center" role="alert" hidden>
            <div id="bsp-error-text" class="bsp-white"></div>
            <div class="bsp-row">
                <button type="button" id="bsp-retry" class="bsp-main">{{ __('site.map3d_retry') }}</button>
                <button type="button" id="bsp-error-close">{{ __('site.map3d_close') }}</button>
            </div>
        </div>

        {{-- Kurze Erklärung beim ersten Start mit dem Finger --}}
        <div id="bsp-hint" class="bsp-center" hidden>
            <div class="bsp-hint-sides">
                <div><svg viewBox="0 0 24 24"><path d="M12 3v18M3 12h18M9 6l3-3 3 3M9 18l3 3 3-3M6 9l-3 3 3 3M18 9l3 3-3 3"/></svg>{{ __('site.map3d_hint_move') }}</div>
                <div><svg viewBox="0 0 24 24"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>{{ __('site.map3d_hint_look') }}</div>
            </div>
            <div class="bsp-dim">{{ __('site.map3d_hint_buttons') }}</div>
            <button type="button" id="bsp-hint-ok" class="bsp-main">{{ __('site.map3d_start') }}</button>
        </div>

        <div id="bsp-top">
            <div class="bsp-title">
                <h3>{{ $mapTitle }}</h3>
                <p>{{ __('site.3d_map_preview_bsp_v46_webgl') }}</p>
            </div>
            <span id="bsp-fps">-- FPS</span>
            {{-- Am Computer eine Leiste, mit dem Finger ein Menü --}}
            <div id="bsp-tools">
                <button type="button" id="bsp-noclip" class="bsp-touch-only" aria-pressed="true">
                    <span>{{ __('site.map3d_noclip') }}</span> <b data-bsp="noclip"></b>
                </button>
                <div class="bsp-touch-only bsp-far">
                    <button type="button" id="bsp-far-less" aria-label="{{ __('site.map3d_far_less') }}">−</button>
                    <span>{{ __('site.draw_distance_short') }}<br><b data-bsp="far"></b></span>
                    <button type="button" id="bsp-far-more" aria-label="{{ __('site.map3d_far_more') }}">+</button>
                </div>
                <label title="{{ __('site.brightness') }}">
                    <span aria-hidden="true">&#9728;</span>
                    <input id="bsp-bright" type="range" min="50" max="250" step="10" value="100" aria-label="{{ __('site.brightness') }}">
                    <span id="bsp-bright-val">100%</span>
                </label>
                <button type="button" id="bsp-wire" aria-pressed="false">{{ __('site.wireframe') }}</button>
                <button type="button" id="bsp-full" aria-pressed="false" hidden>{{ __('site.map3d_fullscreen') }}</button>
                <button type="button" id="bsp-show-hint" class="bsp-touch-only">{{ __('site.controls') }}</button>
            </div>
            <button type="button" id="bsp-menu" class="bsp-icon bsp-touch-only" aria-label="{{ __('site.map3d_menu') }}" aria-expanded="false" aria-controls="bsp-tools">
                <svg viewBox="0 0 24 24"><path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/></svg>
            </button>
            <button type="button" id="bsp-close" class="bsp-icon" aria-label="{{ __('site.map3d_close') }}">
                <svg viewBox="0 0 24 24"><path d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
    </div>

    <script>
        window.q3bspBaseFolder = {{ Illuminate\Support\Js::from(App\Services\GameAssetMapper::urlFor($file->game) ?? '/et-assets') }};
        window.bspConfig = {{ Illuminate\Support\Js::from($viewer) }};
    </script>
    @foreach (['game-shim.js', 'gl-matrix-min.js', 'q3shader.js', 'q3glshader.js', 'q3bsp.js', 'q3movement.js', 'bsp-walk.js', 'viewer.js'] as $script)
        <script src="{{ $asset($script) }}"></script>
    @endforeach
@endpush
