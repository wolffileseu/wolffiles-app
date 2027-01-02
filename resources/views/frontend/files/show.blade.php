<x-layouts.app :title="$file->title" :seo="$seo">
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
{{-- Breadcrumb --}}
<nav class="text-sm text-gray-400 mb-6" style="overflow-wrap: anywhere;">
<a href="{{ route('home') }}" class="hover:text-amber-400">{{ __('messages.home') }}</a> /
<a href="{{ route('files.index') }}" class="hover:text-amber-400">{{ __('messages.files') }}</a> /
@if($file->category?->parent)
<a href="{{ route('categories.show', $file->category->parent) }}" class="hover:text-amber-400">{{ $file->category->parent->name }}</a> /
@endif
<a href="{{ route('categories.show', $file->category) }}" class="hover:text-amber-400">{{ $file->category?->name }}</a> /
<span class="text-gray-300">{{ $file->display_title }}</span>
</nav>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
        {{-- Main Content --}}
        <div class="lg:col-span-2 min-w-0">
            @if($file->has_historical_symbols)
                <div class="mb-4 flex items-start gap-3 rounded-lg border border-gray-600 bg-gray-800/80 px-4 py-3 text-sm text-gray-300">
                    <i class="fas fa-landmark mt-0.5 text-gray-400"></i>
                    <div>
                        {{ __('messages.hist_symbols_notice') }}
                        <a href="{{ route('pages.show', 'historische-symbole') }}" class="text-amber-400 hover:underline whitespace-nowrap">{{ __('messages.hist_symbols_more') }} →</a>
                    </div>
                </div>
            @endif

            {{-- Video Player (if file has playable video) --}}
            @include('frontend.files.partials.video-player', ['file' => $file])

            {{-- Screenshots / Contact Sheets --}}
            @if(!$file->isPlayableVideo() && ($file->screenshots->isNotEmpty() || $file->videoFile()))
                @include('frontend.files.partials._gallery', ['file' => $file])
            @elseif($file->isPlayableVideo() && $file->screenshots->count() > 1)
                {{-- For playable videos: show contact sheets below player as a gallery strip --}}
                <div class="mb-6">
                    <details class="group">
                        <summary class="cursor-pointer text-sm text-gray-400 hover:text-amber-400 inline-flex items-center gap-2 select-none">
                            <svg class="w-4 h-4 transition-transform group-open:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                            </svg>
                            {{ __('site.show_contact_sheets') }} ({{ $file->screenshots->count() }})
                        </summary>
                        <div class="flex space-x-2 mt-3 overflow-x-auto pb-2">
                            @foreach($file->screenshots as $screenshot)
                                <a href="{{ $screenshot->url }}" target="_blank" rel="noopener">
                                    <img src="{{ $screenshot->thumbnail_url }}" alt="{{ __('seo.shot_alt', ['name' => $file->title, 'n' => $loop->iteration]) }}"
                                         class="h-32 object-cover rounded border border-gray-700 hover:border-amber-400 transition-colors"
                                         loading="lazy">
                                </a>
                            @endforeach
                        </div>
                    </details>
                </div>
            @endif

            <div class="flex items-start justify-between gap-4 mb-4">
                <h1 class="text-3xl font-bold text-white" style="overflow-wrap: anywhere;">{{ $file->display_title }}</h1>
                @auth
                    @can('update', $file)
                        <a href="{{ route('filament.admin.resources.files.edit', ['record' => $file->slug]) }}"
                           target="_blank"
                           class="shrink-0 inline-flex items-center gap-2 px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white text-xs font-medium rounded-md transition-colors shadow-sm border border-amber-500/50"
                           title="{{ __('messages.edit_in_admin') }}">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                            </svg>
                            <span>{{ __('messages.edit') }}</span>
                        </a>
                    @endcan
                @endauth
            </div>

            @include('frontend.files.partials._newer_version')

            <livewire:frontend.map-server-activity :file="$file" />

            {{-- 3D-Ansicht der Map --}}
            @if($file->bsp_path)
                @include('frontend.files.partials._map_viewer', ['file' => $file])
            @endif

            {{-- Tags --}}
            @if($file->tags->isNotEmpty())
                <div class="flex flex-wrap gap-2 mb-4">
                    @foreach($file->tags as $tag)
                        <a href="{{ route('files.index', ['tag' => $tag->slug]) }}"
                           class="bg-gray-700 text-gray-300 px-3 py-1 rounded-full text-xs hover:bg-amber-600 hover:text-white transition-colors">
                            {{ $tag->name }}
                        </a>
                    @endforeach
                </div>
            @endif

            {{-- Hinweis der Redaktion --}}
            @if($notice = $file->notice())
                <div class="flex gap-3 rounded-lg p-4 mb-4" style="background: rgba(113, 63, 18, 0.35); border: 1px solid #ca8a04; color: #fef9c3;" role="alert">
                    <span class="text-xl leading-none" aria-hidden="true">⚠️</span>
                    <div class="text-sm" style="overflow-wrap: anywhere;">{!! nl2br(e($notice)) !!}</div>
                </div>
            @endif

            {{-- Description --}}
            <div class="bg-gray-800 rounded-lg border border-gray-700 p-6 mb-6 prose prose-invert max-w-none break-words" style="overflow-wrap: anywhere;">
                @if(filled($file->description))
                    {!! $file->description_html ?? nl2br(e($file->description)) !!}
                @endif
                {{-- Ohne oder mit sehr knapper Beschreibung: was über die Datei bekannt ist, in ganzen Sätzen --}}
                @if(! \App\Support\FileSeo::ownText($file))
                    <p>{{ \App\Support\FileSeo::summary($file) }}</p>
                @endif
            </div>

            {{-- Spielziele --}}
            @if($goals = $file->objectivesFor(app()->getLocale()))
                <div class="bg-gray-800 rounded-lg border border-gray-700 p-6 mb-6">
                    <h2 class="text-lg font-semibold text-white mb-4">{{ __('messages.objectives') }}</h2>
                    <div class="grid sm:grid-cols-2 gap-6">
                        @foreach(['allies', 'axis', 'goals'] as $side)
                            @isset($goals[$side])
                                <div>
                                    @if($side !== 'goals')
                                        <h3 class="flex items-center gap-2 text-amber-400 font-semibold mb-2">
                                            @if(is_file(public_path("et-assets/ui/flag_{$side}.png")))<img loading="lazy" src="/et-assets/ui/flag_{{ $side }}.png" alt="" width="40" height="40">@endif
                                            {{ __('messages.objectives_'.$side) }}
                                        </h3>
                                    @endif
                                    <ul class="list-disc pl-5 space-y-1 text-sm text-gray-200" style="overflow-wrap: anywhere;">
                                        @foreach($goals[$side] as $goal)
                                            @php [$kind, $text] = \App\Models\File::splitObjective($goal, app()->getLocale()); @endphp
                                            <li>@if($kind)<span class="inline-block px-2 rounded text-xs mr-1 {{ in_array($kind, ['primary', 'main'], true) ? 'bg-amber-600 text-white' : 'bg-gray-700 text-gray-300' }}">{{ \App\Models\File::objectiveLabel($kind) }}</span> @endif{{ $text }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endisset
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Reaktionen --}}
            <div class="-mt-3 mb-6">
                @include('partials.reactions', ['reactable' => $file])
            </div>

            {{-- Related Bot Files / Maps (issue #12) --}}
            <div class="mb-6">
                @include('frontend.files.partials._related_bots', ['file' => $file])
                @include('frontend.files.partials._related_maps', ['file' => $file])
            </div>

            {{-- Share Buttons --}}
            <div class="mb-6">
                @include('components.share-buttons', ['url' => route('files.show', $file), 'title' => $file->display_title])
            </div>

            {{-- README --}}
            @php
                $canPickReadme = auth()->check()
                    && \App\Services\ReadmeCandidateService::supports($file->file_extension)
                    && (auth()->id() === $file->user_id || auth()->user()->can('update_file'));
            @endphp
            @if($file->readme_content)
                <div class="bg-gray-800 rounded-lg border border-gray-700 p-4 sm:p-6 mb-6 min-w-0">
                    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 mb-4">
                        <h3 class="text-lg font-semibold text-amber-400 min-w-0 break-all">README
                            @if($file->readme_path)<span class="ml-2 text-xs font-normal text-gray-500 font-mono">{{ $file->readme_path }}</span>@endif
                        </h3>
                        @if($canPickReadme)
                            <a href="{{ route('files.readme.edit', $file) }}" class="text-sm text-amber-400 hover:text-amber-300 whitespace-nowrap">✎ {{ __('upload.readme_change') }}</a>
                        @endif
                    </div>
                    <pre class="text-gray-300 text-xs sm:text-sm whitespace-pre-wrap font-mono max-w-full" style="overflow-wrap: anywhere;">{{ $file->readme_content }}</pre>
                </div>
            @elseif($canPickReadme)
                <div class="mb-6">
                    <a href="{{ route('files.readme.edit', $file) }}" class="text-sm text-amber-400 hover:text-amber-300">📄 {{ __('upload.readme_choose_link') }}</a>
                </div>
            @endif


            {{-- File Contents & Virus Scan --}}
            <div class="mb-6">
                @include('components.file-contents', ['file' => $file])
            </div>

            {{-- Comments --}}
            <div class="bg-gray-800 rounded-lg border border-gray-700 p-6">
                <h3 class="text-lg font-semibold text-white mb-4">{{ __('messages.comments') }} ({{ $file->comments->count() }})</h3>
                @foreach($file->comments as $comment)
                    <div class="border-b border-gray-700 py-4 last:border-0">
                        <div class="flex items-center space-x-2 mb-2">
                            <span class="font-medium text-amber-400">{{ $comment->user?->name ?? __('messages.forum_deleted_user') }}</span><x-birthday-cake :user="$comment->user" />
                            <x-dm-button :user="$comment->user" />
                            <span class="text-gray-500 text-xs">{{ $comment->created_at->diffForHumans() }}</span>
                            @if(auth()->check() && (auth()->id() === $comment->user_id || auth()->user()->isModerator()))
                                <form method="POST" action="{{ route('comments.destroy', $comment) }}" class="ml-auto">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-gray-400 hover:text-red-400 text-xs px-2 py-1" onclick="return confirm(@js(__('site.delete_this_comment')))">{{ __('messages.delete') }}</button>
                                </form>
                            @endif
                        </div>
                        <p class="text-gray-300">{{ $comment->body }}</p>
                        @include('partials.reactions', ['reactable' => $comment, 'compact' => true, 'align' => 'start'])
                    </div>
                @endforeach

                @auth
                    <form method="POST" action="{{ route('comments.store') }}" class="mt-4">
                        @csrf
                        <input type="hidden" name="commentable_type" value="App\Models\File">
                        <input type="hidden" name="commentable_id" value="{{ $file->id }}">
                        <textarea name="body" rows="3" required maxlength="2000" placeholder="{{ __('messages.write_comment') }}"
                                  class="w-full bg-gray-700 border-gray-600 text-white rounded-lg p-3 focus:ring-amber-500 focus:border-amber-500 mb-2">{{ old('body') }}</textarea>
                        @error('body') <p class="text-red-400 text-sm mb-2">{{ $message }}</p> @enderror
                        <button class="bg-amber-600 hover:bg-amber-700 text-white px-6 py-2 rounded-lg text-sm font-medium transition-colors">{{ __('messages.post_comment') }}</button>
                    </form>
                @else
                    <p class="text-gray-400 mt-4">
                        <a href="{{ route('login') }}" class="text-amber-400 hover:underline">{{ __('messages.forum_login_to_reply') }}</a> {{ __('messages.to_comment') }}
                    </p>
                @endauth
            </div>
        </div>

        {{-- Sidebar --}}
        <div class="lg:col-span-1 space-y-6">
            {{-- Test Server Button (Maps only) --}}
            @include('frontend.files.partials._testserver_button', ['file' => $file])

            {{-- Download Box --}}
            <div class="bg-gray-800 rounded-lg border border-gray-700 p-6">
                <a href="{{ route('files.download', $file) }}"
                   class="block w-full bg-amber-600 hover:bg-amber-700 text-white text-center py-4 rounded-lg font-bold text-lg transition-colors mb-4">
                    ↓ {{ __('messages.download') }} ({{ $file->file_size_formatted }})
                </a>

                @auth
                    <div class="flex flex-wrap gap-2" x-data="{ reportOpen: false }">
                        {{-- Favorit Button --}}
                        <form method="POST" action="{{ route('files.favorite', $file) }}" class="flex-auto">
                            @csrf
                            <button class="w-full flex items-center justify-center space-x-2 border {{ $isFavorited ? 'border-amber-500 text-amber-400' : 'border-gray-600 text-gray-300' }} hover:border-amber-500 hover:text-amber-400 py-2.5 px-2 rounded-lg text-sm transition-colors">
                                <svg class="w-4 h-4" fill="{{ $isFavorited ? 'currentColor' : 'none' }}" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z"/>
                                </svg>
                                <span>{{ $isFavorited ? __('messages.favorited') : __('messages.favorite') }}</span>
                            </button>
                        </form>
                        <x-file-list-button :file="$file" class="flex-auto flex items-center justify-center space-x-2 border border-gray-600 text-gray-300 hover:border-amber-500 hover:text-amber-400 py-2.5 px-2 rounded-lg text-sm transition-colors"><span>{{ __('lists.add_short') }}</span></x-file-list-button>

                        {{-- Melden Button --}}
                        <button @click="reportOpen = true"
                                class="flex-auto flex items-center justify-center space-x-2 border border-gray-600 text-gray-300 hover:border-red-500 hover:text-red-400 py-2.5 px-2 rounded-lg text-sm transition-colors">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 21v-4m0 0V5a2 2 0 012-2h6.5l1 1H21l-3 6 3 6h-8.5l-1-1H5a2 2 0 00-2 2zm9-13.5V9"/>
                            </svg>
                            <span>{{ __('messages.report') }}</span>
                        </button>

                        {{-- Report Modal --}}
                        <div x-show="reportOpen" x-cloak
                             class="fixed inset-0 z-50 flex items-center justify-center bg-black/60"
                             @click.self="reportOpen = false"
                             @keydown.escape.window="reportOpen = false">
                            <div class="bg-gray-800 rounded-lg border border-gray-700 p-6 w-full max-w-md mx-4"
                                 x-transition>
                                <h3 class="text-lg font-semibold text-white mb-4">{{ __('messages.report_title') }}</h3>

                                <form method="POST" action="{{ route('reports.store') }}">
                                    @csrf
                                    <input type="hidden" name="reportable_type" value="App\Models\File">
                                    <input type="hidden" name="reportable_id" value="{{ $file->id }}">

                                    {{-- Honeypot --}}
                                    <div class="hidden">
                                        <input type="text" name="website_url" value="" tabindex="-1" autocomplete="off">
                                    </div>

                                    <div class="mb-4">
                                        <label class="block text-sm font-medium text-gray-300 mb-2">{{ __('messages.report_reason') }}</label>
                                        <select name="reason" required class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-2 text-sm">
                                            <option value="">{{ __('messages.select') }}...</option>
                                            <option value="copyright">{{ __('messages.report_copyright') }}</option>
                                            <option value="broken">{{ __('messages.report_broken') }}</option>
                                            <option value="inappropriate">{{ __('messages.report_inappropriate') }}</option>
                                            <option value="spam">{{ __('messages.report_spam') }}</option>
                                            <option value="other">{{ __('messages.report_other') }}</option>
                                        </select>
                                    </div>

                                    <div class="mb-4">
                                        <label class="block text-sm font-medium text-gray-300 mb-2">{{ __('messages.report_description') }}</label>
                                        <textarea name="description" rows="3" maxlength="1000"
                                                  class="w-full bg-gray-700 border-gray-600 text-white rounded-lg px-4 py-2 text-sm"
                                                  placeholder="{{ __('messages.report_description_placeholder') }}"></textarea>
                                    </div>

                                    <div class="flex justify-end space-x-3">
                                        <button type="button" @click="reportOpen = false"
                                                class="px-4 py-2 text-gray-400 hover:text-white text-sm transition-colors">
                                            {{ __('messages.cancel') }}
                                        </button>
                                        <button type="submit"
                                                class="px-4 py-2 bg-red-600 hover:bg-red-700 text-white rounded-lg text-sm font-medium transition-colors">
                                            {{ __('messages.report_submit') }}
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                @endauth
            </div>

            {{-- Alle Versionen dieser Map --}}
            @include('frontend.files.partials._versions')

            {{-- Live Server Stats (Issue #5) --}}
            <x-map-live-stats :stats="$mapLiveStats" />

            {{-- File Info --}}
            <div class="bg-gray-800 rounded-lg border border-gray-700 p-6">
                <h3 class="text-lg font-semibold text-white mb-4">{{ __('messages.file_info') }}</h3>
                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between">
                        <dt class="text-gray-400">{{ __('messages.filename') }}</dt>
                        <dd class="text-gray-200 truncate ml-2">{{ $file->file_name }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-gray-400">{{ __('messages.file_size') }}</dt>
                        <dd class="text-gray-200">{{ $file->file_size_formatted }}</dd>
                    </div>
                    @if($file->map_name)
                    <div class="flex justify-between">
                        <dt class="text-gray-400">{{ __('messages.map_name') }}</dt>
                        <dd class="text-gray-200">{{ $file->map_name }}</dd>
                    </div>
                    @endif
                    <div class="flex justify-between">
                        <dt class="text-gray-400">{{ __('messages.game') }}</dt>
                        <dd class="text-amber-400">{{ $file->game ?? '-' }}</dd>
                    </div>
                    @isset(\App\Models\File::MAP_TYPES[$file->map_type])
                    <div class="flex justify-between">
                        <dt class="text-gray-400">{{ __('messages.map_type') }}</dt>
                        <dd><a href="{{ route('files.index', ['type' => $file->map_type]) }}" class="text-amber-400 hover:underline"><span aria-hidden="true">{{ \App\Models\File::MAP_TYPES[$file->map_type] }}</span> {{ __('messages.map_type_'.$file->map_type) }}</a></dd>
                    </div>
                    @endisset
                    @if($file->version)
                    <div class="flex justify-between">
                        <dt class="text-gray-400">{{ __('messages.version') }}</dt>
                        <dd class="text-gray-200">{{ $file->version }}</dd>
                    </div>
                    @endif
                    <div class="flex justify-between">
                        <dt class="text-gray-400">{{ __('messages.author') }}</dt>
                        <dd class="text-gray-200 text-right ml-2" style="overflow-wrap: anywhere;">{{ \App\Models\File::authorIsUnknown($file->original_author) ? __('messages.unknown_author') : $file->original_author }}</dd>
                    </div>
                    @if($released = \App\Models\File::formatReleased($file->released))
                    <div class="flex justify-between">
                        <dt class="text-gray-400">{{ __('messages.released') }}</dt>
                        <dd class="text-gray-200"@if($file->released_approx) title="{{ __('messages.released_approx_hint') }}"@endif>{{ $file->released_approx ? __('messages.released_approx', ['date' => $released]) : $released }}</dd>
                    </div>
                    @endif
                    @if($file->user)
                        <div class="flex justify-between items-center">
                            <dt class="text-gray-400">{{ __('messages.uploaded_by') }}</dt>
                            <dd class="text-gray-200 flex items-center gap-2">
                                <a href="{{ route('profile.show', $file->user) }}" class="text-amber-400 hover:underline">
                                    {{ $file->user->name }}
                                </a>
                                @auth
                                    @if(auth()->id() !== $file->user->id)
                                        <a href="{{ route('dm.compose', ['to' => $file->user->id]) }}"
                                           class="text-gray-400 hover:text-amber-400 transition-colors"
                                           title="{{ __('messages.dm_send_message') }}">
                                            <svg class="w-4 h-4 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                                            </svg>
                                        </a>
                                    @endif
                                @endauth
                            </dd>
                        </div>
                    @endif
                    <div class="flex justify-between">
                        <dt class="text-gray-400">{{ __('messages.downloads') }}</dt>
                        <dd class="text-gray-200">{{ number_format($file->download_count) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-gray-400">{{ __('messages.uploaded') }}</dt>
                        <dd class="text-gray-200">{{ $file->published_at?->format('d.m.Y') ?? $file->created_at->format('d.m.Y') }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-gray-400">{{ __('messages.category') }}</dt>
                        <dd><a href="{{ route('categories.show', $file->category) }}" class="text-amber-400 hover:underline">{{ $file->category?->name }}</a></dd>
                    </div>
                </dl>
            </div>

            {{-- Rating --}}
            <div class="bg-gray-800 rounded-lg border border-gray-700 p-6">
                <h3 class="text-lg font-semibold text-white mb-4">{{ __('messages.rating') }}</h3>
                <div class="text-center mb-4">
                    <span class="text-4xl font-bold text-amber-400">{{ number_format($file->average_rating, 1) }}</span>
                    <span class="text-gray-400">/5</span>
                    <div class="text-gray-500 text-sm">{{ $file->rating_count }} {{ __('messages.ratings') }}</div>
                </div>
                @auth
                    <form method="POST" action="{{ route('files.rate', $file) }}" class="flex justify-center space-x-1">
                        @csrf
                        @for($i = 1; $i <= 5; $i++)
                            <button name="rating" value="{{ $i }}"
                                    class="text-2xl {{ ($userRating?->rating ?? 0) >= $i ? 'text-amber-400' : 'text-gray-600' }} hover:text-amber-400 transition-colors">★</button>
                        @endfor
                    </form>
                @endauth
            </div>

            {{-- #32 Detailed Rating Criteria --}}
            @include('components.criteria-rating', ['file' => $file])

            {{-- Passender Wiki-Artikel --}}
            @if($article)
            <div class="bg-gray-800 rounded-lg border border-gray-700 p-6">
                <h3 class="text-lg font-semibold text-white mb-4">{{ __('seo.wiki_about') }}</h3>
                <a href="{{ route('wiki.show', $article->slug) }}" class="text-amber-400 hover:underline">{{ $article->localizedTitle() }}</a>
            </div>
            @endif

            {{-- Gleiche Reihe, gleicher Autor, ähnliche Dateien --}}
            @foreach($related as $group)
            <div class="bg-gray-800 rounded-lg border border-gray-700 p-6">
                <h3 class="text-lg font-semibold text-white mb-4">{{ $group['title'] }}</h3>
                <div class="space-y-3">
                    @foreach($group['files'] as $rel)
                        <a href="{{ route('files.show', $rel) }}" class="flex items-center space-x-3 hover:bg-gray-700 rounded p-2 -mx-2 transition-colors">
                            <div class="w-16 h-10 bg-gray-700 rounded overflow-hidden flex-shrink-0">
                                @if($rel->thumbnail_url)
                                    <img src="{{ $rel->thumbnail_url }}" alt="{{ $rel->display_title }}" class="w-full h-full object-cover" loading="lazy" width="320" height="180">
                                @endif
                            </div>
                            <div class="min-w-0">
                                <div class="text-sm text-gray-200 truncate">{{ $rel->display_title }}</div>
                                <div class="text-xs text-gray-500">↓ {{ $rel->download_count }}</div>
                            </div>
                        </a>
                    @endforeach
                </div>
            </div>
            @endforeach

            {{-- Neueste Maps --}}
            @if($file->isMap() && ($newest = \App\Support\RelatedFiles::newestMaps()->where('id', '!=', $file->id)->take(5))->isNotEmpty())
            <div class="bg-gray-800 rounded-lg border border-gray-700 p-6">
                <h3 class="text-lg font-semibold text-white mb-4">{{ __('seo.newest_maps') }}</h3>
                <ul class="space-y-1 text-sm">
                    @foreach($newest as $map)
                        <li><a href="{{ route('files.show', $map) }}" class="text-gray-300 hover:text-amber-400">{{ $map->display_title }}</a></li>
                    @endforeach
                </ul>
            </div>
            @endif
            {{-- Recently Viewed --}}
            @include('components.recently-viewed')
        </div>
    </div>
</div>

</x-layouts.app>