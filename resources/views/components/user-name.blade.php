@props(['user' => null])
{{-- Name mit Link zum Profil; bei gelöschten und gesperrten Konten nur „User Deleted“ oder „User Blocked“ --}}
@if($user && ! $user->isGone())<a href="{{ route('profile.show', $user) }}" {{ $attributes->class('text-amber-400 hover:underline') }}>{{ $user->name }}</a>@else<span {{ $attributes->class('text-gray-400') }}>{{ App\Models\User::label($user) }}</span>@endif
