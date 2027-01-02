<x-layouts.app :title="__('site.claim_player_profile')">
<div class="max-w-2xl mx-auto px-4 py-8">
    <a href="{{ route('tracker.player.show', $player) }}" class="text-amber-400 hover:text-amber-300 text-sm">&larr; {{ __('site.back_to_player') }}</a>

    <div class="bg-gray-800 rounded-lg p-6 mt-4 mb-6">
        <h1 class="text-2xl font-bold text-amber-500 mb-2">{{ __('site.claim_player_profile') }}</h1>
        <div class="flex items-center gap-3 bg-gray-700/50 rounded-lg p-4">
            @if($player->country_code)
            <img width="20" height="12" loading="lazy" src="/images/flags/{{ strtolower($player->country_code) }}.svg" class="w-5 h-3 rounded-sm" alt="{{ __('site.country_flag', ['country' => strtoupper($player->country_code)]) }}">
            @endif
            <span class="text-white font-semibold">{!! $player->name_html ?? e($player->name_clean ?? __('site.unknown')) !!}</span>
            <span class="text-gray-400 text-sm ml-auto">ELO {{ number_format($player->elo_rating) }}</span>
        </div>
        <p class="text-gray-400 text-sm mt-3">
            {{ __('site.by_claiming_this_profile_you_confirm_that_this') }}
        </p>
    </div>

    <form method="POST" action="{{ route('tracker.claim.player.store', $player) }}" class="space-y-6">
        @csrf

        <div>
            <label for="proof_type" class="block text-sm text-gray-300 mb-1">{{ __('site.how_can_you_prove_this_is_you') }} *</label>
            <select name="proof_type" id="proof_type" required
                    class="w-full bg-gray-800 border border-gray-700 rounded-lg px-4 py-2 text-white focus:border-amber-500">
                <option value="">{{ __('site.select') }}</option>
                <option value="guid" {{ old('proof_type') === 'guid' ? 'selected' : '' }}>{{ __('site.i_know_my_et_guid') }}</option>
                <option value="screenshot" {{ old('proof_type') === 'screenshot' ? 'selected' : '' }}>{{ __('site.i_can_provide_a_screenshot') }}</option>
                <option value="server_admin" {{ old('proof_type') === 'server_admin' ? 'selected' : '' }}>{{ __('site.i_am_a_server_admin') }}</option>
                <option value="known_player" {{ old('proof_type') === 'known_player' ? 'selected' : '' }}>{{ __('site.i_am_a_well_known_community_member') }}</option>
                <option value="other" {{ old('proof_type') === 'other' ? 'selected' : '' }}>{{ __('site.other_proof') }}</option>
            </select>
            @error('proof_type') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="message" class="block text-sm text-gray-300 mb-1">{{ __('site.your_message_to_the_moderators') }} *</label>
            <textarea name="message" id="message" rows="4" required minlength="10"
                      placeholder="{{ __('site.explain_why_this_is_your_player_profile_include') }}"
                      class="w-full bg-gray-800 border border-gray-700 rounded-lg px-4 py-2 text-white placeholder-gray-500 focus:border-amber-500 focus:ring-1 focus:ring-amber-500">{{ old('message') }}</textarea>
            @error('message') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
            <p class="text-gray-500 text-xs mt-1">{{ __('site.minimum_10_characters_the_more_detail_you') }}</p>
        </div>

        <div class="flex gap-3 pt-4">
            <button type="submit" class="px-6 py-2.5 bg-amber-600 text-white rounded-lg font-medium hover:bg-amber-500 transition">
                {{ __('site.submit_claim') }}
            </button>
            <a href="{{ route('tracker.player.show', $player) }}" class="px-6 py-2.5 bg-gray-700 text-gray-300 rounded-lg hover:bg-gray-600 transition">
                {{ __('messages.cancel') }}
            </a>
        </div>
    </form>
</div>
</x-layouts.app>
