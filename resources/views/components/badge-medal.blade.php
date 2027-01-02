@props(['badge', 'size' => 'md', 'locked' => false])
{{-- Abzeichen als Medaille: Metall = Stufe, Zeichen = Gruppe. Mit aria-hidden="true" ohne eigenen Namen, wenn der Name daneben steht. --}}
@php
    $tier = max(1, min(5, (int) ($badge->tier ?? 1)));
    $px = ['sm' => 20, 'md' => 44, 'lg' => 72][$size] ?? 44;
    $hidden = $locked && $badge->is_secret;
    $rank = $size === 'sm' || $hidden ? 1 : $tier; // Kranz, Stern und Strahlen nur, wo man sie erkennt
    // Glanz, Grundton, Schatten, Feld oben, Feld unten
    [$light, $mid, $dark, $top, $bottom] = [
        ['#c3c9d2', '#7d8694', '#4b5563', '#3b4350', '#262c36'],
        ['#ffd3ac', '#c67c42', '#6e3c18', '#47301f', '#1c120b'],
        ['#ffffff', '#aab5c3', '#56616f', '#3b4656', '#171c24'],
        ['#fff3b5', '#eab022', '#8a5a06', '#54400f', '#211704'],
        ['#eafffc', '#6fc7c2', '#22646b', '#15505a', '#071c22'],
        ['#ffffff', '#a9c1ff', '#5a55d8', '#37349a', '#131238'],
    ][$locked ? 0 : $tier];
    // Zeichen nach Slug oder Gruppe. Später angelegte Abzeichen: ihr Emoji, sonst der Anfangsbuchstabe.
    $icon = trim((string) $badge->icon);
    $icon = mb_strlen($icon) <= 8 && ! preg_match('/[a-z<>&]/i', $icon) ? $icon : '';
    $own = in_array($badge->slug, ['pioneer', 'secret-agent'], true);
    $symbol = $hidden ? '' : ($own ? $badge->slug : ($icon === '' ? (string) $badge->group : ''));
    $known = preg_match('/^[a-z-]+$/', $symbol) && view()->exists('components.badge-symbols.'.$symbol);
    $letter = $hidden ? '?' : ($icon ?: mb_strtoupper(mb_substr($badge->label(), 0, 1)));
    $tint = ! $known && ! $locked && preg_match('/^#[0-9a-f]{6}$/i', (string) $badge->color) ? $badge->color : null;
    $name = $hidden ? __('badges.secret_desc') : $badge->label().' ('.__('badges.tier.'.$tier).($locked ? ', '.__('badges.locked') : '').')';
    $id = 'bm'.Illuminate\Support\Str::random(8);
    $shield = 'M48 13C56 18 66 20.5 75 20.500V46C75 64 63 76.5 48 84 33 76.5 21 64 21 46V20.500C30 20.5 40 18 48 13Z';
@endphp
<svg {{ $attributes->class(['inline-block flex-shrink-0 align-middle']) }} width="{{ $px }}" height="{{ $px }}"
     viewBox="{{ $size === 'sm' ? '12 12.5 72 72' : ($rank < 3 ? '5 5 86 86' : '0 0 96 96') }}" focusable="false"
     @unless($attributes->has('aria-hidden')) role="img" aria-label="{{ $name }}" @endunless>
    <defs>
        <linearGradient id="{{ $id }}m" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0" stop-color="{{ $light }}"/><stop offset=".38" stop-color="{{ $mid }}"/><stop offset=".55" stop-color="{{ $light }}"/><stop offset=".72" stop-color="{{ $mid }}"/><stop offset="1" stop-color="{{ $dark }}"/>
        </linearGradient>
        <linearGradient id="{{ $id }}f" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{{ $top }}"/><stop offset="1" stop-color="{{ $bottom }}"/></linearGradient>
        <linearGradient id="{{ $id }}s" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="{{ $light }}"/><stop offset="1" stop-color="{{ $mid }}"/></linearGradient>
    </defs>
    @if($rank === 5)
        <g fill="{{ $mid }}" opacity=".55">
            @for($a = 15; $a < 360; $a += 30)<path d="M48 0 53 34h-10Z" transform="rotate({{ $a }} 48 49)"/>@endfor
        </g>
    @endif
    @if($rank >= 3)
        @foreach(['', 'translate(96 0) scale(-1 1)'] as $side)
            <g transform="{{ $side }}" fill="url(#{{ $id }}m)" stroke="{{ $dark }}" stroke-width=".7">
                <path d="M47 89.5A39.5 39.5 0 0 1 12 34" fill="none" stroke="{{ $mid }}" stroke-width="1.8"/>
                @for($a = 10; $a <= 122; $a += 16)<path d="M48 96.5C42 94.5 40 90 41 85 46.5 86.5 49 91 48 96.5Z" transform="rotate({{ $a }} 48 50)"/><path d="M50 88C44 88.5 40 86 39 81.5 45 80.5 49 83.5 50 88Z" transform="rotate({{ $a + 4 }} 48 50)"/>@endfor
            </g>
        @endforeach
    @endif
    <path d="{{ $shield }}" fill="url(#{{ $id }}m)" stroke="{{ $dark }}" stroke-width="1.5"/>
    <path d="{{ $shield }}" fill="url(#{{ $id }}f)" stroke="{{ $dark }}" stroke-width="1.5" transform="translate(48 48) scale(.82) translate(-48 -48)"/>
    @if($tint)
        <path d="{{ $shield }}" fill="{{ $tint }}" opacity=".45" transform="translate(48 48) scale(.82) translate(-48 -48)"/>
    @endif
    @if($rank >= 2)
        <path d="{{ $shield }}" fill="none" stroke="{{ $mid }}" stroke-width="1.2" opacity=".7" transform="translate(48 48) scale(.74) translate(-48 -48)"/>
    @endif
    <g fill="url(#{{ $id }}s)" color="{{ $light }}" @if($size === 'sm') transform="translate(48 47) scale(1.18) translate(-48 -47)" @endif>
        @if($known)
            @include('components.badge-symbols.'.$symbol, ['cut' => $bottom])
        @else
            <text x="48" y="48" text-anchor="middle" dominant-baseline="central" font-size="30" font-weight="800" font-family="ui-sans-serif,system-ui,sans-serif">{{ $letter }}</text>
        @endif
    </g>
    @if($rank >= 4)
        <path d="M48 1 51.2 8.6 59.4 9.3 53.2 14.7 55.1 22.7 48 18.4 40.9 22.7 42.8 14.7 36.6 9.3 44.8 8.600Z" fill="url(#{{ $id }}s)" stroke="{{ $dark }}" stroke-width="1.2"/>
    @endif
</svg>
