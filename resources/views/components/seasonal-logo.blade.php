{{-- Saisonale Deko auf dem Logo (Mütze, Hasenohren …), automatisch wie die Effekte --}}
@php($s = \App\Support\Seasons::active())
@if ($s && \App\Models\Setting::get('seasonal_logo', true))
    @switch($s['effect'])
        @case('snow')
            {{-- Weihnachtsmütze schräg auf dem „W“ --}}
            <svg class="absolute pointer-events-none" style="left:13%;top:-34%;width:15%;transform:rotate(-10deg)" viewBox="0 0 100 80" aria-hidden="true">
                <path d="M14 62 C 22 30, 46 6, 72 10 C 86 12, 94 26, 92 40 C 88 30, 80 24, 72 26 C 66 36, 66 50, 70 62 Z" fill="#dc2626"/>
                <path d="M72 10 C 86 12, 94 26, 92 40 C 88 30, 80 24, 72 26 Z" fill="#b91c1c"/>
                <path d="M30 36 C 40 22, 54 14, 66 14" stroke="#f87171" stroke-width="3" fill="none" stroke-linecap="round" opacity=".6"/>
                <rect x="8" y="58" width="68" height="15" rx="7.5" fill="#f9fafb"/>
                <rect x="8" y="58" width="68" height="6" rx="3" fill="#ffffff"/>
                <circle cx="92" cy="44" r="8.5" fill="#f9fafb"/>
                <circle cx="90" cy="42" r="3" fill="#ffffff"/>
            </svg>
            @break
        @case('eggs')
            {{-- Hasenohren hinter dem „W“ + Osterei --}}
            <svg class="absolute pointer-events-none -z-0" style="left:16%;top:-38%;width:9%" viewBox="0 0 60 70" aria-hidden="true">
                <g transform="rotate(-14 20 60)"><ellipse cx="20" cy="32" rx="9" ry="28" fill="#f3f4f6"/><ellipse cx="20" cy="34" rx="4.5" ry="20" fill="#f9a8d4"/></g>
                <g transform="rotate(12 40 60)"><ellipse cx="40" cy="32" rx="9" ry="28" fill="#f3f4f6"/><ellipse cx="40" cy="34" rx="4.5" ry="20" fill="#f9a8d4"/></g>
            </svg>
            <svg class="absolute pointer-events-none" style="right:-3%;bottom:-6%;width:7%;transform:rotate(14deg)" viewBox="0 0 30 38" aria-hidden="true">
                <ellipse cx="15" cy="20" rx="12" ry="16" fill="#34d399"/><path d="M3 18 h24 v5 h-24z" fill="#fde047"/>
                <circle cx="9" cy="30" r="2" fill="#f472b6"/><circle cx="15" cy="31" r="2" fill="#f472b6"/><circle cx="21" cy="30" r="2" fill="#f472b6"/>
            </svg>
            @break
        @case('halloween')
            {{-- Hexenhut auf dem „W“ --}}
            <svg class="absolute pointer-events-none" style="left:13%;top:-28%;width:13%;transform:rotate(-10deg)" viewBox="0 0 100 90" aria-hidden="true">
                <path d="M30 70 L 52 8 C 56 2, 62 4, 66 10 L 74 22 L 62 20 L 72 70 Z" fill="#3b2a63" stroke="#a78bfa" stroke-width="2.5" stroke-linejoin="round"/>
                <ellipse cx="50" cy="72" rx="46" ry="9" fill="#4c1d95" stroke="#a78bfa" stroke-width="2.5"/>
                <rect x="30" y="60" width="42" height="8" fill="#f59e0b"/>
                <rect x="46" y="59" width="10" height="10" rx="1.5" fill="none" stroke="#fde68a" stroke-width="2"/>
            </svg>
            @break
        @case('fireworks')
        @case('confetti')
            {{-- Partyhut --}}
            <svg class="absolute pointer-events-none" style="left:17%;top:-30%;width:8%;transform:rotate(-14deg)" viewBox="0 0 50 70" aria-hidden="true">
                <path d="M6 64 L 25 8 L 44 64 Z" fill="#f59e0b"/>
                <path d="M12 46 L 38 46 L 41 55 L 9 55 Z" fill="#ef4444"/><path d="M18 28 L 32 28 L 34 36 L 16 36 Z" fill="#3b82f6"/>
                <circle cx="25" cy="7" r="6" fill="#fde047"/>
                <rect x="3" y="62" width="44" height="6" rx="3" fill="#a855f7"/>
            </svg>
            @break
    @endswitch
@endif
