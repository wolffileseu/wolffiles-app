{{-- Alle Versionen derselben Map, neueste zuerst. Braucht $file und $versions (File::familyVersions()) --}}
@if($versions->isNotEmpty())
    <section id="versions" class="bg-gray-800 rounded-lg border border-gray-700 p-6" aria-labelledby="versions-title">
        <h3 id="versions-title" class="text-lg font-semibold text-white mb-4">{{ __('messages.versions') }} <span class="text-gray-400 text-sm font-normal">({{ $versions->count() }})</span></h3>
        <ul class="space-y-3">
            @foreach($versions as $v)
                @php
                    $current = $v->id === $file->id;
                    $released = \App\Models\File::formatReleased($v->released);
                @endphp
                <li class="rounded-lg border p-3 {{ $current ? 'border-amber-500' : 'border-gray-700' }}" @if($current) aria-current="true" @endif>
                    <div class="flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="text-sm font-semibold" style="overflow-wrap: anywhere;">
                                @if($current)
                                    <span class="text-white">{{ $v->display_title }}</span>
                                @else
                                    <a href="{{ route('files.show', $v) }}" class="text-amber-400 hover:underline">{{ $v->display_title }}</a>
                                @endif
                            </div>
                            @if($loop->first || $current)
                                <div class="flex flex-wrap gap-1 mt-1 text-xs">
                                    @if($loop->first)<span class="bg-amber-600 text-white px-2 py-0.5 rounded">{{ __('messages.version_newest') }}</span>@endif
                                    @if($current)<span class="bg-gray-700 text-gray-300 px-2 py-0.5 rounded">{{ __('messages.version_current') }}</span>@endif
                                </div>
                            @endif
                            <div class="text-xs text-gray-400 mt-1">
                                @if($released)
                                    {{ __('messages.version_released', ['date' => $v->released_approx ? __('messages.released_approx', ['date' => $released]) : $released]) }}
                                @else
                                    {{ __('messages.version_uploaded', ['date' => ($v->published_at ?? $v->created_at)?->format('d.m.Y') ?? '–']) }}
                                @endif
                            </div>
                            <div class="text-xs text-gray-400">{{ $v->file_size_formatted }} · {{ trans_choice('messages.version_downloads', $v->download_count, ['count' => number_format($v->download_count)]) }}</div>
                        </div>
                        <a href="{{ route('files.download', $v) }}" aria-label="{{ __('messages.version_download', ['title' => $v->display_title]) }}"
                           title="{{ __('messages.version_download', ['title' => $v->display_title]) }}"
                           class="flex-shrink-0 flex items-center justify-center bg-amber-600 hover:bg-amber-700 text-white font-bold text-lg rounded-lg transition-colors" style="width: 48px; height: 48px;">
                            <span aria-hidden="true">↓</span>
                        </a>
                    </div>
                </li>
            @endforeach
        </ul>
    </section>
@endif
