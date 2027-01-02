<x-filament-panels::page>
<div>
    <p style="font-size:.85rem;opacity:.75;margin:0 0 1rem">
        {{ __('These files have the same name without the version number and are in the same category. Tick what belongs together and choose the newest version.') }}
        <strong>{{ __(':count suggestions', ['count' => $total]) }}</strong>
    </p>

    @if (! $items)
        <div style="padding:2rem;text-align:center;opacity:.6">{{ __('No suggestions left.') }}</div>
    @endif

    @foreach ($items as $item)
        @php($ids = $item['files']->pluck('id')->all())
        <div wire:key="group-{{ implode('-', $ids) }}" x-data="{ ids: @js(array_map('strval', $ids)), newest: @js((string) $ids[0]) }"
             style="border-radius:.6rem;background:rgba(127,127,127,.1);padding:.75rem 1rem;margin-bottom:.75rem">
            <div style="overflow-x:auto">
                <table style="width:100%;font-size:.85rem;border-collapse:collapse">
                    @foreach ($item['files'] as $f)
                        <tr wire:key="file-{{ $f->id }}">
                            <td style="padding:.3rem .5rem .3rem 0;width:1%">
                                <input type="checkbox" value="{{ $f->id }}" x-model="ids" aria-label="{{ $f->title }}">
                            </td>
                            <td style="padding:.3rem .5rem;min-width:14rem">
                                <a href="{{ route('files.show', $f->slug) }}" target="_blank" rel="noopener" style="font-weight:600;text-decoration:underline">{{ $f->display_title }}</a>
                                @if ($item['size'][$f->id] > 1)
                                    <span style="opacity:.7">({{ trans_choice('messages.versions_count', $item['size'][$f->id], ['count' => $item['size'][$f->id]]) }})</span>
                                @endif
                                <div style="opacity:.7;font-size:.75rem;word-break:break-all">#{{ $f->id }} · {{ $f->file_name }}@if ($f->map_name) · {{ $f->map_name }}@endif</div>
                            </td>
                            <td style="padding:.3rem .5rem;opacity:.8;font-size:.75rem">
                                {{ $f->category?->parent?->name }} → {{ $f->category?->name }}@if ($f->game) · {{ $f->game }}@endif
                                <div>{{ $f->original_author }}</div>
                            </td>
                            <td style="padding:.3rem .5rem;opacity:.8;font-size:.75rem;white-space:nowrap">
                                @if ($date = \App\Models\File::formatReleased($f->released))
                                    <div>{{ __('Released :date', ['date' => ($f->released_approx ? 'ca. ' : '').$date]) }}</div>
                                @endif
                                <div>{{ __('Uploaded :date', ['date' => $f->created_at?->format('d.m.Y')]) }} · {{ $f->file_size_formatted }}</div>
                            </td>
                            <td style="padding:.3rem 0;white-space:nowrap;width:1%">
                                <label style="font-size:.75rem">
                                    <input type="radio" value="{{ $f->id }}" x-model="newest" x-bind:disabled="! ids.includes(@js((string) $f->id))"> {{ __('Newest version') }}
                                </label>
                            </td>
                        </tr>
                    @endforeach
                </table>
            </div>
            <div style="display:flex;gap:.5rem;margin-top:.5rem;flex-wrap:wrap">
                <button type="button" x-on:click="$wire.joinFiles(ids.map(Number), Number(newest))" x-bind:disabled="ids.length < 2 || ! ids.includes(newest)" wire:loading.attr="disabled"
                        x-bind:style="{ opacity: ids.length < 2 || ! ids.includes(newest) ? .4 : 1 }"
                        style="padding:.35rem .8rem;border-radius:.5rem;font-size:.8rem;font-weight:600;background:#16a34a;color:#fff">{{ __('Join') }}</button>
                <button type="button" x-on:click="confirm(@js(__('Never suggest the ticked files as versions again?'))) && $wire.dismissFiles(ids.map(Number))" x-bind:disabled="ids.length < 2" wire:loading.attr="disabled"
                        x-bind:style="{ opacity: ids.length < 2 ? .4 : 1 }"
                        style="padding:.35rem .8rem;border-radius:.5rem;font-size:.8rem;font-weight:600;background:rgba(127,127,127,.3)">{{ __('Not related') }}</button>
            </div>
        </div>
    @endforeach

    @if ($pages > 1)
        <div style="display:flex;gap:.5rem;align-items:center;justify-content:center;margin-top:.5rem">
            <button type="button" wire:click="goTo({{ $page - 1 }})" @disabled($page <= 1)
                    style="padding:.35rem .7rem;border-radius:.5rem;background:rgba(127,127,127,.15)">‹</button>
            <span style="font-size:.85rem">{{ __('Page :page of :pages', ['page' => $page, 'pages' => $pages]) }}</span>
            <button type="button" wire:click="goTo({{ $page + 1 }})" @disabled($page >= $pages)
                    style="padding:.35rem .7rem;border-radius:.5rem;background:rgba(127,127,127,.15)">›</button>
        </div>
    @endif
</div>
</x-filament-panels::page>
