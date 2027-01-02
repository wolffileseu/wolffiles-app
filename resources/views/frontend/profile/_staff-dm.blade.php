{{-- Private Discord-Nachrichten, nur fürs Team --}}
@php
    $dmUser = auth()->user();
    $dm = \App\Services\StaffDm::settings($dmUser);
@endphp
<div class="scard" id="section-staff-dm">
    <div class="scard-head">
        <span class="text-lg">📨</span>
        <div>
            <h2 class="text-sm font-semibold text-white" style="font-family:'Rajdhani',sans-serif;">{{ __('staff_dm.settings_title') }}</h2>
            <p class="text-xs text-gray-400 mt-0.5">{{ __('staff_dm.settings_intro') }}</p>
        </div>
    </div>
    <div class="scard-body">
        @if(! $dmUser->discord_id)
            <p class="text-sm text-gray-300 mb-3">{{ __('staff_dm.link_first') }}</p>
            <a href="{{ route('auth.discord.redirect') }}" class="inline-flex items-center gap-2 px-5 py-2 rounded-lg text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-500 transition-colors">{{ __('site.connect_discord') }}</a>
        @else
            @if($dm['error'])
                <div role="alert" class="mb-4 p-3 rounded-lg border border-red-500 text-sm text-red-300" style="background:rgba(239,68,68,.08);">
                    {{ $dm['error'] === 'account' ? __('staff_dm.error_account') : __('staff_dm.error_closed') }}
                </div>
            @endif
            @error('kinds.*')<p class="text-red-400 text-xs mb-3">{{ $message }}</p>@enderror
            <form method="POST" action="{{ route('profile.staff-dm.update') }}" id="staffDmForm">
                @csrf
                <div class="flex gap-4 mb-2 text-xs">
                    <button type="button" class="py-2 text-amber-400 hover:text-amber-300" onclick="staffDmAll(true)">{{ __('staff_dm.all') }}</button>
                    <button type="button" class="py-2 text-gray-400 hover:text-gray-200" onclick="staffDmAll(false)">{{ __('staff_dm.none') }}</button>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6">
                    @foreach(\App\Services\StaffDm::kindsFor($dmUser) as $kind)
                        <label class="flex items-center gap-3 py-2 text-sm text-gray-200 cursor-pointer">
                            <input type="checkbox" name="kinds[]" value="{{ $kind }}" @checked(in_array($kind, $dm['kinds'], true)) class="w-4 h-4 rounded border-gray-600 bg-gray-900 text-amber-600">
                            <span>{{ __('staff_dm.kind_'.$kind) }}</span>
                        </label>
                    @endforeach
                </div>
                <p class="text-xs text-gray-400 mt-3">{{ __('staff_dm.hint') }}</p>
            </form>
            <form method="POST" action="{{ route('profile.staff-dm.test') }}" id="staffDmTest">@csrf</form>
            <div class="flex flex-wrap gap-3 mt-4">
                <button type="submit" form="staffDmForm" class="px-5 py-2 rounded-lg text-sm font-semibold text-black" style="background:linear-gradient(135deg,#f59e0b,#ea580c);">{{ __('staff_dm.save') }}</button>
                <button type="submit" form="staffDmTest" class="px-5 py-2 rounded-lg text-sm font-semibold text-gray-200 border border-gray-600 hover:border-gray-400">{{ __('staff_dm.test_button') }}</button>
            </div>
            <script>function staffDmAll(on){document.querySelectorAll('#staffDmForm input[type=checkbox]').forEach(function(c){c.checked=on;});}</script>
        @endif
    </div>
</div>
