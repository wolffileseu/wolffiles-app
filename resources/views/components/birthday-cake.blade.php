@props(['user' => null])
@if ($user && $user->hasBirthdayToday())<span title="{{ __('seasonal.birthday_today', ['name' => $user->name]) }}" class="inline-block align-middle ml-0.5" role="img" aria-label="{{ __('seasonal.birthday_today', ['name' => $user->name]) }}">🎂</span>@endif
