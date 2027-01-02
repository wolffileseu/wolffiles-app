@php
    $labels = ['open' => __('Waiting'), 'invalid' => __('Check failed'), 'published' => __('Published'), 'rejected' => __('Rejected')];
    $kinds = ['new' => __('New map'), 'update' => __('Other version of a known map'), 'repair' => __('Replaces broken files'), 'local' => __('Only on this server, not on GitHub')];
    $errors = [
        'empty' => __('file is empty'), 'too_large' => __('file is too large'), 'unpack_log' => __('output of an unpacker instead of the file'), 'web_page' => __('web page instead of the file'),
        'not_way' => __('no waypoint file'), 'no_nodes' => __('no waypoints'), 'no_links' => __('waypoints are not connected'), 'damaged' => __('file is damaged'), 'not_text' => __('no text file'), 'syntax' => __('brackets or quotes do not match'), 'name' => __('file name not allowed'),
    ];
    $box = 'border-radius:.6rem;background:rgba(127,127,127,.1);padding:.75rem 1rem;margin-bottom:.75rem';
    $btn = 'padding:.4rem .8rem;border-radius:.5rem;font-size:.8rem;font-weight:600';
    $summary = fn ($v) => $v ? trim(($v['nodes'] ?? 0).' '.__('waypoints').' · '.($v['goals'] ?? 0).' '.__('goals').' · '.($v['saved'] ?? $v['date'] ?? ''), ' ·') : '–';
@endphp
<x-filament-panels::page>
<div>
    <p style="font-size:.85rem;opacity:.8;margin:0 0 .75rem">{{ __('Bot scripts run as programs on the servers of other people. Look at marked lines before you approve.') }}</p>

    <div style="{{ $box }};font-size:.85rem;display:flex;gap:.75rem;flex-wrap:wrap;align-items:center;justify-content:space-between">
        <div>
            @if (! $status['token'])<div style="color:#dc2626;font-weight:600">{{ __('GITHUB_TOKEN is missing: nothing can be published.') }}</div>@endif
            @if ($status['at'])
                {{ __('Last sync with GitHub: :date', ['date' => \Carbon\Carbon::parse($status['at'])->format('d.m.Y H:i')]) }}
                @if ($status['ok'])<span style="color:#16a34a">{{ __('successful') }}</span>@else<div style="color:#dc2626">{{ $status['error'] }}</div>@endif
            @else
                {{ __('Not synced with GitHub yet.') }}
            @endif
        </div>
        <button type="button" wire:click="syncNow" wire:loading.attr="disabled" style="{{ $btn }};background:rgba(127,127,127,.25)">{{ __('Sync now') }}</button>
    </div>

    <div style="display:flex;gap:.4rem;flex-wrap:wrap;margin-bottom:.75rem">
        @foreach ($labels as $key => $label)
            <button type="button" wire:click="show('{{ $key }}')" @if ($tab === $key) aria-current="true" @endif
                    style="{{ $btn }};{{ $tab === $key ? 'background:#b45309;color:#fff' : 'background:rgba(127,127,127,.2)' }}">{{ $label }} ({{ $tabs[$key] }})</button>
        @endforeach
    </div>

    @if ($items->isEmpty())<div style="padding:2rem;text-align:center;opacity:.6">{{ __('Nothing here.') }}</div>@endif

    @if ($tab === 'open' && $items->isNotEmpty())
        <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:.75rem">
            <button type="button" wire:click="$set('selected', @js($items->pluck('id')->map(fn ($i) => (string) $i)->all()))" style="{{ $btn }};background:rgba(127,127,127,.2)">{{ __('Select all on this page') }}</button>
            <button type="button" x-on:click="$wire.selected.length && confirm(@js(__('Publish the selected maps?'))) && $wire.approve($wire.selected)" wire:loading.attr="disabled" style="{{ $btn }};background:#15803d;color:#fff">{{ __('Approve selected') }}</button>
            <button type="button" x-on:click="$wire.selected.length && confirm(@js(__('Reject the selected maps?'))) && $wire.reject($wire.selected)" wire:loading.attr="disabled" style="{{ $btn }};background:rgba(127,127,127,.3)">{{ __('Reject selected') }}</button>
        </div>
    @endif

    @foreach ($items as $s)
        <div wire:key="s-{{ $s->id }}" style="{{ $box }}">
            <div style="display:flex;gap:.75rem;align-items:flex-start;flex-wrap:wrap">
                @if ($tab === 'open')<input type="checkbox" value="{{ $s->id }}" wire:model="selected" aria-label="{{ $s->map }}" style="margin-top:.3rem">@endif
                <div style="flex:1;min-width:14rem;font-size:.85rem">
                    <div><strong style="font-family:monospace;font-size:.95rem;word-break:break-all">{{ $s->map }}</strong> <span style="opacity:.7">{{ strtoupper($s->game) }} · {{ $kinds[$s->kind] ?? $s->kind }}</span></div>
                    <div>{{ __('Suggested') }}: {{ $summary($s->report) }}</div>
                    @if ($s->kind !== 'new' && $tab !== 'published')<div style="opacity:.75">{{ __('In the collection') }}: {{ ($now[$s->id]['state'] ?? '') === 'broken' ? __('broken') : $summary($now[$s->id]) }}</div>@endif
                    <div style="opacity:.75">
                        @if ($s->file)<a href="{{ route('files.show', $s->file->slug) }}" target="_blank" rel="noopener" style="text-decoration:underline">{{ $s->file->title }}</a> · @endif{{ $s->created_at?->format('d.m.Y H:i') }}
                        @if ($s->commit) · <a href="https://github.com/{{ \App\Services\Omnibot\GitHub::repo() }}/commit/{{ $s->commit }}" target="_blank" rel="noopener" style="text-decoration:underline">{{ substr($s->commit, 0, 7) }}</a>@endif
                    </div>
                    <div style="display:flex;gap:.35rem;flex-wrap:wrap;margin-top:.35rem">
                        @foreach ($s->files as $f)
                            @if (str_ends_with(strtolower($f['name']), '.gm'))
                                <button type="button" wire:click="read({{ $s->id }}, @js($f['name']))" style="{{ $btn }};padding:.15rem .5rem;background:rgba(127,127,127,.2)">{{ $f['name'] }} ({{ number_format($f['size'] / 1024, 1) }} KB)</button>
                            @else
                                <span style="padding:.15rem .5rem;font-size:.8rem">{{ $f['name'] }} ({{ number_format($f['size'] / 1024, 1) }} KB)</span>
                            @endif
                        @endforeach
                    </div>
                    @foreach ($s->report['errors'] ?? [] as $name => $error)
                        <div style="color:#dc2626">{{ $name }}: {{ $errors[$error] ?? $error }}@if ($s->status !== 'invalid') – {{ __('will not be published') }}@endif</div>
                    @endforeach
                    @foreach ($s->report['warnings'] ?? [] as $name => $lines)
                        <div style="color:#d97706;margin-top:.25rem">⚠ {{ __('Unusual commands in :file, line:', ['file' => $name]) }}
                            @foreach ($lines as $line)<div style="font-family:monospace;font-size:.75rem;word-break:break-all">{{ $line }}</div>@endforeach
                        </div>
                    @endforeach
                    @if ($s->error)<div style="color:#dc2626;margin-top:.25rem">{{ $s->error }}</div>@endif
                </div>
                <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                    @if ($tab === 'open')<button type="button" wire:click="approve([{{ $s->id }}])" wire:loading.attr="disabled" style="{{ $btn }};background:#15803d;color:#fff">{{ $s->status === 'failed' ? __('Try again') : __('Approve') }}</button>@endif
                    @if (in_array($tab, ['open', 'invalid'], true))<button type="button" wire:click="reject([{{ $s->id }}])" wire:loading.attr="disabled" style="{{ $btn }};background:rgba(127,127,127,.3)">{{ __('Reject') }}</button>@endif
                    @if ($tab === 'rejected')<button type="button" wire:click="reopen({{ $s->id }})" style="{{ $btn }};background:rgba(127,127,127,.3)">{{ __('Suggest again') }}</button>@endif
                </div>
            </div>
            @if ($openId === $s->id && $text !== null)
                <pre style="margin-top:.6rem;max-height:28rem;overflow:auto;font-size:.75rem;background:rgba(127,127,127,.12);padding:.75rem;border-radius:.5rem">{{ $text }}</pre>
            @endif
        </div>
    @endforeach

    @if ($pages > 1)
        <div style="display:flex;gap:.5rem;align-items:center;justify-content:center;margin-top:.5rem">
            <button type="button" wire:click="goTo({{ $page - 1 }})" @disabled($page <= 1) style="{{ $btn }};background:rgba(127,127,127,.15)">‹</button>
            <span style="font-size:.85rem">{{ __('Page :page of :pages', ['page' => $page, 'pages' => $pages]) }}</span>
            <button type="button" wire:click="goTo({{ $page + 1 }})" @disabled($page >= $pages) style="{{ $btn }};background:rgba(127,127,127,.15)">›</button>
        </div>
    @endif
</div>
</x-filament-panels::page>
