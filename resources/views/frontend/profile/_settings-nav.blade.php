{{-- Seitenleiste der Einstellungen: am Rechner eine feste Karte, am Handy eine Zeile zum Wischen --}}
@php
    $user = auth()->user();
    $icons = [
        'image' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5L5 20"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'bell' => '<path d="M6 9a6 6 0 1 1 12 0c0 6 2.5 7 2.5 7h-17S6 15 6 9"/><path d="M10 20a2 2 0 0 0 4 0"/>',
        'send' => '<path d="M22 3 2 10l7 3 3 7 10-17Z"/><path d="m9 13 5-4"/>',
        'key' => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'chat' => '<path d="M21 12a8 8 0 0 1-8 8H4l2-3a8 8 0 1 1 15-5Z"/>',
        'shield' => '<path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6l-8-3Z"/>',
        'trash' => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>',
    ];
    $groups = [
        __('messages.profile') => array_filter([
            ['#section-avatar', 'image', __('messages.avatar')],
            ['#section-profile', 'user', __('messages.public_profile')],
            ['#section-notifs', 'bell', __('messages.notifications')],
            $user->isModerator() && \App\Services\StaffDm::configured() ? ['#section-staff-dm', 'send', __('staff_dm.settings_nav')] : null,
        ]),
        __('messages.security') => [
            ['#section-password', 'key', __('messages.password')],
            ['#section-discord', 'chat', 'Discord', $user->discord_id ? 'on' : 'off'],
            [route('settings.privacy'), 'shield', __('messages.privacy_settings')],
        ],
    ];
@endphp
<nav class="snav" aria-label="{{ __('messages.settings') }}">
    <a href="{{ route('profile.show', $user) }}" class="snav-me">
        <img src="{{ $user->avatar ? \Storage::disk('s3')->url($user->avatar) : 'https://ui-avatars.com/api/?name='.urlencode($user->name).'&background=d97706&color=000&size=80' }}" alt="" width="40" height="40">
        <span><strong>{{ $user->name }}</strong><small>{{ __('site.settings_view_profile') }}</small></span>
    </a>
    @foreach($groups as $title => $links)
        <div class="snav-group">
            <div class="snav-title">{{ $title }}</div>
            @foreach($links as $link)
                <a href="{{ $link[0] }}" class="snav-item">
                    <svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons[$link[1]] !!}</svg>
                    <span>{{ $link[2] }}</span>
                    @isset($link[3])
                        <i class="snav-dot {{ $link[3] }}" title="{{ $link[3] === 'on' ? __('site.settings_connected') : __('site.not_connected') }}"></i>
                    @endisset
                </a>
            @endforeach
        </div>
    @endforeach
    <div class="snav-group">
        <a href="#section-danger" class="snav-item danger">
            <svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons['trash'] !!}</svg>
            <span>{{ __('messages.delete_account') }}</span>
        </a>
    </div>
</nav>
