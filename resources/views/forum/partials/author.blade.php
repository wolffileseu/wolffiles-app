{{-- Wer den Beitrag geschrieben hat: am Rechner eine Spalte, am Handy eine Kopfzeile. Nur Angaben, die auch im öffentlichen Profil stehen. --}}
@php($author = $post->user)
<div class="md:w-48 flex-shrink-0 bg-gray-800/80 p-4 border-b md:border-b-0 md:border-r border-gray-700">
    @if($author && ! $author->isGone())
        <div class="flex md:flex-col items-center gap-3">
            <a href="{{ route('profile.show', $author) }}" class="relative flex-shrink-0 w-14 h-14 md:w-20 md:h-20" aria-hidden="true" tabindex="-1">
                <span class="flex w-full h-full rounded-full bg-gray-600 items-center justify-center text-white font-bold text-2xl">{{ mb_strtoupper(mb_substr($author->name, 0, 1)) }}</span>
                @if($author->avatar)
                    {{-- Fehlt das Bild, bleibt der Buchstabe darunter sichtbar --}}
                    <img src="{{ $author->avatar_url }}" alt="" loading="lazy" onerror="this.remove()" class="absolute inset-0 w-full h-full rounded-full object-cover bg-gray-900">
                @endif
                @if($author->isOnline())
                    <span class="absolute bottom-0 right-0 md:bottom-1 md:right-1 w-3.5 h-3.5 rounded-full bg-green-500 border-2 border-gray-800" title="{{ __('messages.online') }}"></span>
                @endif
            </a>
            <div class="min-w-0 flex-1 md:flex-none md:w-full md:text-center">
                <a href="{{ route('profile.show', $author) }}" class="text-white hover:text-amber-400 font-semibold text-sm break-words transition">{{ $author->name }}</a><x-birthday-cake :user="$author" />
                <div class="flex flex-wrap md:justify-center gap-1 mt-1 text-xs">
                    @if($author->isAdmin())
                        <span class="px-2 py-0.5 rounded bg-red-500/15 text-red-400">{{ __('messages.forum_admin') }}</span>
                    @elseif($author->isModerator())
                        <span class="px-2 py-0.5 rounded bg-yellow-500/15 text-yellow-400">{{ __('messages.forum_moderator') }}</span>
                    @endif
                    @if($author->id === (int) $thread->user_id)
                        <span class="px-2 py-0.5 rounded bg-blue-500/15 text-blue-400">{{ __('messages.forum_starter') }}</span>
                    @endif
                </div>
                @if(($medals = App\Services\AchievementService::showcase($author)->take(4))->isNotEmpty())
                    <div class="flex md:justify-center gap-1.5 mt-1.5">
                        @foreach($medals as $badge)
                            @php($hidden = $badge->hiddenFor(auth()->user()))
                            <span title="{{ $hidden ? __('badges.secret_desc') : $badge->label().': '.$badge->hint() }}"><x-badge-medal :badge="$badge" :locked="$hidden" size="sm" class="w-6 h-6" /></span>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
        <dl class="flex flex-wrap md:block gap-x-4 gap-y-1 mt-3 md:pt-3 md:border-t border-gray-700 text-xs">
            @foreach(array_filter([
                __('messages.forum_posts') => number_format($author->forum_posts_count),
                __('messages.forum_files') => $author->approved_files_count ? number_format($author->approved_files_count) : null,
                __('messages.member_since') => $author->created_at?->translatedFormat('M Y'),
                __('messages.forum_clan') => $author->clan,
            ]) as $label => $value)
                <div class="flex gap-1.5 md:justify-between md:py-0.5">
                    <dt class="text-gray-400">{{ $label }}</dt>
                    <dd class="text-gray-200 md:text-right break-words min-w-0">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
        @auth
            @if(auth()->id() !== $author->id)
                <a href="{{ route('dm.compose', ['to' => $author->id]) }}" class="hidden md:block mt-3 text-center text-xs text-gray-300 hover:text-white border border-gray-600 hover:border-gray-400 rounded py-1.5 transition">
                    <i class="fas fa-envelope mr-1"></i>{{ __('messages.dm_send_message') }}
                </a>
            @endif
        @endauth
    @else
        <div class="flex md:flex-col items-center gap-3 text-sm text-gray-400">
            <span class="w-14 h-14 md:w-20 md:h-20 rounded-full bg-gray-700 flex items-center justify-center text-2xl">?</span>
            {{ App\Models\User::label($author) }}
        </div>
    @endif
</div>
