{{-- Nur die Liste: Teil der Seite und Antwort auf ?partial=1 --}}
<p class="ob-muted text-sm mb-2" data-count>{{ trans_choice('omnibot.count', $maps->total(), ['count' => number_format($maps->total(), 0, '', ' ')]) }}</p>
@if($maps->isEmpty())
    <p class="ob-card p-6 text-center">{{ __('omnibot.none_found') }}</p>
@else
    <ul class="ob-card ob-rows">
        @foreach($maps as $m)
            @php
                $site = $m['site'];
                $label = $m['label'];
                $facts = array_filter([
                    empty($m['nodes']) ? null : trans_choice('omnibot.nodes', $m['nodes'], ['count' => $m['nodes']]),
                    empty($m['nodes']) ? null : trans_choice('omnibot.goals', $m['goals'], ['count' => $m['goals']]),
                    isset($m['date']) ? __('omnibot.saved', ['date' => \Carbon\Carbon::parse($m['date'])->isoFormat('MMM YYYY')]) : null,
                    __('omnibot.origin_'.$m['origin']),
                    ($m['version'] ?? 0) >= 9 ? __('omnibot.needs_09') : null,
                ]);
            @endphp
            <li class="ob-row">
                <div class="ob-thumb">
                    @if($site && isset($thumbs[$site['id']]))
                        <img src="{{ $thumbs[$site['id']] }}" alt="" loading="lazy" width="80" height="60">
                    @else
                        <span aria-hidden="true">🤖</span>
                    @endif
                </div>
                <div class="min-w-0 flex-1">
                    <div class="ob-name">
                        @if($site)<a href="{{ route('files.show', $site['slug']) }}">{{ $label }}</a>@else{{ $label }}@endif
                        <span class="ob-state ob-{{ $m['state'] }}" title="{{ __('omnibot.state_'.$m['state'].'_hint') }}">{{ __('omnibot.state_'.$m['state']) }}</span>
                        @if($m['state'] !== 'broken' && empty($m['published']))<span class="ob-state" title="{{ __('omnibot.unchecked_hint') }}">{{ __('omnibot.unchecked') }}</span>@endif
                    </div>
                    @if($site && mb_strtolower($site['title']) !== str_replace('_', ' ', mb_strtolower($label)) && mb_strtolower($site['title']) !== mb_strtolower($label))<div class="ob-title">{{ $site['title'] }}</div>@endif
                    <div class="ob-muted text-xs">{{ implode(' · ', $facts) }}</div>
                </div>
                @if($m['state'] !== 'broken')
                    <div class="ob-actions">
                        <button type="button" class="ob-btn ob-plain" data-add="{{ $label }}" aria-label="{{ __('omnibot.add', ['map' => $label]) }}" title="{{ __('omnibot.add', ['map' => $label]) }}">+</button>
                        <a class="ob-btn" rel="nofollow" href="{{ route('tools.omnibot.download', ['map' => $m['name']] + ($game === 'et' ? [] : ['game' => $game])) }}" aria-label="{{ __('omnibot.download_map', ['map' => $label]) }}"><span aria-hidden="true">⬇</span><span class="hidden sm:inline">{{ __('omnibot.download') }}</span></a>
                    </div>
                @endif
            </li>
        @endforeach
    </ul>
    @if($maps->hasPages())
        <nav class="flex justify-center items-center gap-3 mt-4" aria-label="{{ __('omnibot.pages') }}">
            @if($maps->previousPageUrl())<a class="ob-btn ob-plain" data-page rel="prev" href="{{ $maps->previousPageUrl() }}" aria-label="{{ __('omnibot.previous') }}">←</a>@endif
            <span class="ob-muted text-sm">{{ __('omnibot.page', ['page' => $maps->currentPage(), 'pages' => $maps->lastPage()]) }}</span>
            @if($maps->nextPageUrl())<a class="ob-btn ob-plain" data-page rel="next" href="{{ $maps->nextPageUrl() }}" aria-label="{{ __('omnibot.next') }}">→</a>@endif
        </nav>
    @endif
@endif
