<x-filament-panels::page>
<div x-data="{ big: null, bigName: '' }" x-on:keydown.escape.window="big = null">
    <div style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;margin-bottom:.25rem">
        @foreach (['pending' => __('Offen'), 'flagged' => __('NS-Symbol'), 'safe' => __('Harmlos')] as $key => $label)
            <button type="button" wire:click="setStatus('{{ $key }}')"
                    style="padding:.4rem .8rem;border-radius:.5rem;font-size:.85rem;font-weight:600;
                           {{ $status === $key ? 'background:#dc2626;color:#fff' : 'background:rgba(127,127,127,.15)' }}">
                {{ $label }} ({{ $counts[$key] ?? 0 }})
            </button>
        @endforeach
        <span style="margin-left:auto;font-size:.85rem;opacity:.75">
            {{ __('Markierte Dateien:') }} <strong>{{ $flaggedFiles }}</strong>
        </span>
    </div>

    <p style="font-size:.8rem;opacity:.7;margin:0">
        {{ __('Sortiert nach Trefferwahrscheinlichkeit.') }} <strong>G</strong> {{ __('= Geometrie-Detektor (Hakenkreuz-Form, ab ca. 0,15 auffällig),') }}
        <strong>K</strong> {{ __('= Bildmodell. Die Entscheidung gilt für alle Dateien mit diesem Bild.') }}
        {{ __('„Harmlos“ = kein verfassungswidriges Kennzeichen (z. B. ET-Achsen-Emblem, Eisernes Kreuz, Wehrmachtsbalkenkreuz).') }}
    </p>

    @if ($status === 'pending' && $items->count())
        <div>
            <button type="button" wire:click="pageSafe"
                    wire:confirm="{{ __('Alle :count Bilder dieser Seite als harmlos markieren?', ['count' => $items->count()]) }}"
                    style="padding:.4rem .8rem;border-radius:.5rem;font-size:.85rem;background:#16a34a;color:#fff;font-weight:600">
                {{ __('Ganze Seite harmlos') }}
            </button>
        </div>
    @endif

    @if (! $items->count())
        <div style="padding:2rem;text-align:center;opacity:.6">{{ __('Keine Bilder in dieser Liste.') }}</div>
    @endif

    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:.75rem">
        @foreach ($items as $it)
            <div wire:key="img-{{ $it->id }}"
                 style="border-radius:.6rem;overflow:hidden;background:rgba(127,127,127,.1);border:2px solid {{ $it->status === 'flagged' ? '#dc2626' : ($it->status === 'safe' ? '#16a34a' : 'transparent') }}">
                <div style="aspect-ratio:1/1;background:#111;display:flex;align-items:center;justify-content:center;cursor:pointer"
                     x-on:click="big = @js(route('symbol-review.preview', $it->id)); bigName = @js($it->sample_path)" title="{{ __('Groß anzeigen') }}">
                    @if ($it->thumb)
                        <img src="data:image/jpeg;base64,{{ base64_encode($it->thumb) }}" alt=""
                             style="max-width:100%;max-height:100%;object-fit:contain;image-rendering:auto">
                    @else
                        <span style="font-size:.75rem;opacity:.6;padding:.5rem;text-align:center;word-break:break-all">{{ basename($it->sample_path) }}</span>
                    @endif
                </div>
                <div style="padding:.4rem .5rem;font-size:.72rem;line-height:1.3">
                    <div style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis" title="{{ $it->sample_path }}">{{ basename($it->sample_path) }}</div>
                    <div style="opacity:.7">
                        G {{ number_format($it->geo_score, 2, ',', '') }} · K {{ number_format($it->clip_score, 2, ',', '') }}
                        · <a href="#" wire:click.prevent="toggleOpen({{ $it->id }})" style="text-decoration:underline">{{ $it->occurrences_count }} {{ $it->occurrences_count === 1 ? __('Datei') : __('Dateien') }}</a>
                        @if ($it->source === 'name') · {{ __('Name') }} @endif
                    </div>
                </div>
                <div style="display:flex;gap:.25rem;padding:0 .5rem .5rem">
                    @if ($it->status !== 'flagged')
                        <button type="button" wire:click="decide({{ $it->id }}, 'flagged')"
                                style="flex:1;padding:.3rem;border-radius:.4rem;font-size:.75rem;font-weight:600;background:#dc2626;color:#fff">{{ __('NS-Symbol') }}</button>
                    @endif
                    @if ($it->status !== 'safe')
                        <button type="button" wire:click="decide({{ $it->id }}, 'safe')"
                                style="flex:1;padding:.3rem;border-radius:.4rem;font-size:.75rem;font-weight:600;background:#16a34a;color:#fff">{{ __('Harmlos') }}</button>
                    @endif
                    @if ($it->status !== 'pending')
                        <button type="button" wire:click="decide({{ $it->id }}, 'pending')"
                                style="padding:.3rem .5rem;border-radius:.4rem;font-size:.75rem;background:rgba(127,127,127,.25)" title="{{ __('Zurück auf offen') }}">↺</button>
                    @endif
                </div>
            </div>
            @if ($openId === $it->id && $open)
                <div style="grid-column:1/-1;padding:.75rem;border-radius:.6rem;background:rgba(127,127,127,.12);font-size:.8rem">
                    <strong>{{ __('Vorkommen') }} ({{ $open->count() }}{{ $open->count() >= 200 ? '+' : '' }}):</strong>
                    <ul style="margin:.4rem 0 0;padding-left:1rem;max-height:240px;overflow:auto">
                        @foreach ($open as $o)
                            <li>
                                <a href="{{ route('files.show', $o->slug) }}" target="_blank" style="text-decoration:underline">{{ $o->title }}</a>
                                <span style="opacity:.6">({{ $o->game }}) – {{ $o->path }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        @endforeach
    </div>

    @if ($pages > 1)
        <div style="display:flex;gap:.5rem;align-items:center;justify-content:center;margin-top:.5rem">
            <button type="button" wire:click="goTo({{ $page - 1 }})" @disabled($page <= 1)
                    style="padding:.35rem .7rem;border-radius:.5rem;background:rgba(127,127,127,.15)">‹</button>
            <span style="font-size:.85rem">{{ __('Seite :page / :pages (:total Bilder)', ['page' => $page, 'pages' => $pages, 'total' => $total]) }}</span>
            <button type="button" wire:click="goTo({{ $page + 1 }})" @disabled($page >= $pages)
                    style="padding:.35rem .7rem;border-radius:.5rem;background:rgba(127,127,127,.15)">›</button>
        </div>
    @endif

    <template x-teleport="body">
        <div x-show="big" x-cloak x-on:click="big = null" style="position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,.88);cursor:zoom-out">
            <div style="position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:1.5rem">
                <img x-bind:src="big" alt="" style="width:min(92vw,800px);height:min(80vh,800px);object-fit:contain">
                <div x-text="bigName" style="color:#ddd;font-size:.8rem;margin-top:.75rem;word-break:break-all;text-align:center;max-width:92vw"></div>
            </div>
        </div>
    </template>
</div>
</x-filament-panels::page>
