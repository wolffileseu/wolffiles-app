<x-layouts.app :title="__('site.claim_server')">
<div class="max-w-2xl mx-auto px-4 py-8">
    <a href="{{ route('tracker.server.show', $server) }}" class="text-amber-400 hover:text-amber-300 text-sm">&larr; {{ __('site.back_to_server') }}</a>

    <div class="bg-gray-800 rounded-lg p-6 mt-4 mb-6">
        <h1 class="text-2xl font-bold text-amber-500 mb-2">{{ __('site.claim_server') }}</h1>
        <div class="flex items-center gap-3 bg-gray-700/50 rounded-lg p-4">
            <span class="inline-block w-3 h-3 rounded-full {{ $server->is_online ? 'bg-green-500' : 'bg-red-500' }}"></span>
            <div>
                <span class="text-white font-semibold">{!! $server->hostname_html ?: e($server->hostname_clean ?: $server->full_address) !!}</span>
                <div class="text-gray-400 text-xs">{{ $server->ip }}:{{ $server->port }}</div>
            </div>
            <span class="text-gray-400 text-sm ml-auto">{{ $server->current_players }}/{{ $server->max_players }}</span>
        </div>
        <p class="text-gray-400 text-sm mt-3">
            {{ __('site.as_server_owner_you_can_add_a_description') }}
        </p>
    </div>

    <form method="POST" action="{{ route('tracker.claim.server.store', $server) }}" class="space-y-6">
        @csrf

        {{-- Proof Section --}}
        <div class="bg-gray-800/50 rounded-lg p-5 border border-gray-700">
            <h2 class="text-white font-semibold mb-4">{{ __('site.verification') }}</h2>

            <div class="mb-4">
                <label for="proof_type" class="block text-sm text-gray-300 mb-1">{{ __('site.how_can_you_prove_ownership') }} *</label>
                <select name="proof_type" id="proof_type" required
                        class="w-full bg-gray-800 border border-gray-700 rounded-lg px-4 py-2 text-white focus:border-amber-500">
                    <option value="">{{ __('site.select') }}</option>
                    <option value="server_admin" {{ old('proof_type') === 'server_admin' ? 'selected' : '' }}>{{ __('site.i_have_rcon_admin_access') }}</option>
                    <option value="server_hoster" {{ old('proof_type') === 'server_hoster' ? 'selected' : '' }}>{{ __('site.i_pay_for_host_this_server') }}</option>
                    <option value="ip_owner" {{ old('proof_type') === 'ip_owner' ? 'selected' : '' }}>{{ __('site.i_own_this_ip_address') }}</option>
                    <option value="other" {{ old('proof_type') === 'other' ? 'selected' : '' }}>{{ __('messages.other') }}</option>
                </select>
                @error('proof_type') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="message" class="block text-sm text-gray-300 mb-1">{{ __('site.proof_message_to_moderators') }} *</label>
                <textarea name="message" id="message" rows="4" required minlength="10"
                          placeholder="{{ __('site.explain_how_you_can_prove_ownership_for_example') }}"
                          class="w-full bg-gray-800 border border-gray-700 rounded-lg px-4 py-2 text-white placeholder-gray-500 focus:border-amber-500 focus:ring-1 focus:ring-amber-500">{{ old('message') }}</textarea>
                @error('message') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
        </div>

        {{-- Server Details Section --}}
        <div class="bg-gray-800/50 rounded-lg p-5 border border-gray-700">
            <h2 class="text-white font-semibold mb-1">{{ __('site.server_details') }}</h2>
            <p class="text-gray-500 text-xs mb-4">{{ __('site.optional_shown_on_your_server_page_after') }}</p>

            <div class="mb-4">
                <label for="server_description" class="block text-sm text-gray-300 mb-1">{{ __('site.server_description') }}</label>
                <textarea name="server_description" id="server_description" rows="3"
                          placeholder="{{ __('site.tell_players_about_your_server_rules_mods') }}"
                          class="w-full bg-gray-800 border border-gray-700 rounded-lg px-4 py-2 text-white placeholder-gray-500 focus:border-amber-500 focus:ring-1 focus:ring-amber-500">{{ old('server_description', $server->description) }}</textarea>
                @error('server_description') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                <div>
                    <label for="server_website" class="block text-sm text-gray-300 mb-1">{{ __('site.website') }}</label>
                    <input type="url" name="server_website" id="server_website" value="{{ old('server_website', $server->server_website) }}"
                           placeholder="https://www.yourserver.com"
                           class="w-full bg-gray-800 border border-gray-700 rounded-lg px-4 py-2 text-white placeholder-gray-500 focus:border-amber-500">
                    @error('server_website') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="server_discord" class="block text-sm text-gray-300 mb-1">Discord</label>
                    <input type="text" name="server_discord" id="server_discord" value="{{ old('server_discord', $server->server_discord) }}"
                           placeholder="https://discord.gg/... or Username#1234"
                           class="w-full bg-gray-800 border border-gray-700 rounded-lg px-4 py-2 text-white placeholder-gray-500 focus:border-amber-500">
                    @error('server_discord') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
            </div>

            <div>
                <label for="server_email" class="block text-sm text-gray-300 mb-1">{{ __('site.contact_email') }}</label>
                <input type="email" name="server_email" id="server_email" value="{{ old('server_email', $server->server_email) }}"
                       placeholder="admin@yourserver.com"
                       class="w-full bg-gray-800 border border-gray-700 rounded-lg px-4 py-2 text-white placeholder-gray-500 focus:border-amber-500">
                @error('server_email') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="flex gap-3 pt-4">
            <button type="submit" class="px-6 py-2.5 bg-amber-600 text-white rounded-lg font-medium hover:bg-amber-500 transition">
                {{ __('site.submit_server_claim') }}
            </button>
            <a href="{{ route('tracker.server.show', $server) }}" class="px-6 py-2.5 bg-gray-700 text-gray-300 rounded-lg hover:bg-gray-600 transition">
                {{ __('messages.cancel') }}
            </a>
        </div>
    </form>
</div>
</x-layouts.app>
