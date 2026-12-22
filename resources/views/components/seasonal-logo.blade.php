{{-- Saisonale Deko auf dem Logo (Mütze, Hasenohren …), automatisch wie die Effekte --}}
@php($s = \App\Support\Seasons::active())
@if ($s && \App\Models\Setting::get('seasonal_logo', true))
    @switch($s['logo'] ?? null)
        @case('santa')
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
        @case('bunny')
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
        @case('witch')
            {{-- Hexenhut auf dem „W“ --}}
            <svg class="absolute pointer-events-none" style="left:13%;top:-28%;width:13%;transform:rotate(-10deg)" viewBox="0 0 100 90" aria-hidden="true">
                <path d="M30 70 L 52 8 C 56 2, 62 4, 66 10 L 74 22 L 62 20 L 72 70 Z" fill="#3b2a63" stroke="#a78bfa" stroke-width="2.5" stroke-linejoin="round"/>
                <ellipse cx="50" cy="72" rx="46" ry="9" fill="#4c1d95" stroke="#a78bfa" stroke-width="2.5"/>
                <rect x="30" y="60" width="42" height="8" fill="#f59e0b"/>
                <rect x="46" y="59" width="10" height="10" rx="1.5" fill="none" stroke="#fde68a" stroke-width="2"/>
            </svg>
            @break
        @case('party')
            {{-- Partyhut --}}
            <svg class="absolute pointer-events-none" style="left:17%;top:-30%;width:8%;transform:rotate(-14deg)" viewBox="0 0 50 70" aria-hidden="true">
                <path d="M6 64 L 25 8 L 44 64 Z" fill="#f59e0b"/>
                <path d="M12 46 L 38 46 L 41 55 L 9 55 Z" fill="#ef4444"/><path d="M18 28 L 32 28 L 34 36 L 16 36 Z" fill="#3b82f6"/>
                <circle cx="25" cy="7" r="6" fill="#fde047"/>
                <rect x="3" y="62" width="44" height="6" rx="3" fill="#a855f7"/>
            </svg>
            @break
        @case('crown')
            {{-- Krone auf dem „W“ --}}
            <svg class="absolute pointer-events-none" style="left:14%;top:-30%;width:11%;transform:rotate(-10deg)" viewBox="0 0 60 44" aria-hidden="true">
                <path d="M4 38 L 8 10 L 20 24 L 30 4 L 40 24 L 52 10 L 56 38 Z" fill="#fbbf24" stroke="#b45309" stroke-width="2" stroke-linejoin="round"/>
                <rect x="4" y="34" width="52" height="7" rx="2" fill="#f59e0b" stroke="#b45309" stroke-width="2"/>
                <circle cx="30" cy="4" r="3.5" fill="#ef4444"/><circle cx="8" cy="10" r="3" fill="#3b82f6"/><circle cx="52" cy="10" r="3" fill="#10b981"/>
                <circle cx="30" cy="30" r="3" fill="#ef4444"/>
            </svg>
            @break
        @case('heart')
            {{-- Herz am Logo --}}
            <svg class="absolute pointer-events-none" style="left:15%;top:-26%;width:8%;transform:rotate(-14deg)" viewBox="0 0 40 36" aria-hidden="true">
                <path d="M20 34 C 6 24, 0 16, 2 9 C 4 2, 14 0, 20 8 C 26 0, 36 2, 38 9 C 40 16, 34 24, 20 34 Z" fill="#ec4899" stroke="#fbcfe8" stroke-width="2"/>
                <path d="M9 10 C 10 6, 14 6, 15 8" stroke="#fff" stroke-width="2.5" fill="none" stroke-linecap="round" opacity=".7"/>
            </svg>
            @break
        @case('helmet')
            {{-- Stahlhelm (passend zu Wolfenstein) --}}
            <svg class="absolute pointer-events-none" style="left:12%;top:-30%;width:14%;transform:rotate(-8deg)" viewBox="0 0 80 46" aria-hidden="true">
                <path d="M8 36 C 8 14, 24 4, 40 4 C 56 4, 72 14, 72 36 Z" fill="#4d5b3a" stroke="#2f3a22" stroke-width="2"/>
                <path d="M2 38 C 20 34, 60 34, 78 38 L 76 43 C 58 40, 22 40, 4 43 Z" fill="#3f4a2f" stroke="#2f3a22" stroke-width="2"/>
                <path d="M22 14 C 30 9, 44 8, 54 12" stroke="#6b7a52" stroke-width="3" fill="none" stroke-linecap="round"/>
            </svg>
            @break
    @endswitch
@endif
