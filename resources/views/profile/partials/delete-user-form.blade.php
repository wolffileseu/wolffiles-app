<div>
    <p class="text-sm text-gray-400 mb-4">{{ __('site.once_your_account_is_deleted_all_of_its') }}</p>
    <button type="button" onclick="document.getElementById('deleteModal').classList.remove('hidden')"
            class="px-4 py-2 rounded-lg text-sm font-semibold text-white bg-red-700 hover:bg-red-600 transition-colors"
            style="font-family:'Rajdhani',sans-serif;">
        ⚠️ {{ __('messages.delete_account') }}
    </button>
    <div id="deleteModal" class="hidden fixed inset-0 z-50 flex items-center justify-center" style="background:rgba(0,0,0,.7);">
        <div class="bg-gray-800 border border-red-800 rounded-lg p-6 max-w-md w-full mx-4">
            <h3 class="text-lg font-semibold text-white mb-2">{{ __('messages.delete_account') }}</h3>
            <p class="text-sm text-gray-400 mb-4">{{ __('site.please_enter_your_password_to_confirm') }}</p>
            <form method="POST" action="{{ route('profile.destroy.post') }}">
                @csrf
                <input type="password" name="password" placeholder="{{ __('messages.password') }}"
                       class="w-full bg-gray-900 border border-gray-600 rounded-lg px-3 py-2 text-white text-sm mb-4 outline-none focus:border-red-600">
                @error('password', 'userDeletion')
                    <p class="text-red-400 text-xs mb-3">{{ $message }}</p>
                @enderror
                <div class="flex justify-end gap-2">
                    <button type="button" onclick="document.getElementById('deleteModal').classList.add('hidden')"
                            class="px-4 py-2 rounded-lg text-sm text-gray-400 border border-gray-600 hover:border-gray-400 transition-all">
                        {{ __('messages.cancel') }}
                    </button>
                    <button type="submit"
                            class="px-4 py-2 rounded-lg text-sm font-semibold text-white bg-red-700 hover:bg-red-600 transition-colors">
                        {{ __('messages.delete_account') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
