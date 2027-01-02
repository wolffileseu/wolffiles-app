<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight flex items-center gap-2">
            <a href="{{ route('bug.index') }}" class="text-gray-500 hover:text-indigo-600">🐛 {{ __('site.bug_tracker') }}</a>
            <span class="text-gray-400">/</span>
            <span>{{ __('site.report_a_bug') }}</span>
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ route('bug.store') }}" class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg p-6 space-y-5">
                @csrf

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('site.project') }} *</label>
                    <select name="project_slug" required class="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 text-sm">
                        @foreach($projects as $p)
                            <option value="{{ $p->slug }}" @selected(old('project_slug', $selected?->slug) === $p->slug)>{{ $p->icon }} {{ $p->name }}</option>
                        @endforeach
                    </select>
                    @error('project_slug') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('messages.forum_thread_title') }} *</label>
                    <input type="text" name="title" required minlength="3" maxlength="255" value="{{ old('title') }}"
                           placeholder="{{ __('site.short_descriptive_summary') }}"
                           class="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 text-sm">
                    @error('title') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('messages.description') }} *</label>
                    <textarea name="description" rows="10" required minlength="10" maxlength="20000"
                              placeholder="{{ __('site.bug_description_help') }}"
                              class="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 text-sm font-mono">{{ old('description') }}</textarea>
                    @error('description') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>

                <div class="grid grid-cols-3 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('site.type') }}</label>
                        <select name="type" class="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 text-sm">
                            @foreach($types as $t)
                                <option value="{{ $t->value }}" @selected(old('type', 'bug') === $t->value)>{{ $t->icon() }} {{ $t->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('site.severity') }}</label>
                        <select name="severity" class="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 text-sm">
                            @foreach($severities as $s)
                                <option value="{{ $s->value }}" @selected(old('severity', 'minor') === $s->value)>{{ $s->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('site.priority') }}</label>
                        <select name="priority" class="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 text-sm">
                            @foreach($priorities as $p)
                                <option value="{{ $p->value }}" @selected(old('priority', 'normal') === $p->value)>{{ $p->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('site.affected_version_optional') }}</label>
                    <input type="text" name="affected_version" maxlength="50" value="{{ old('affected_version') }}"
                           placeholder="e.g. v1.2.3"
                           class="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 text-sm">
                </div>

                <div class="flex justify-end gap-3 pt-2">
                    <a href="{{ route('bug.index') }}" class="px-4 py-2 text-sm text-gray-600 dark:text-gray-400 hover:underline">{{ __('messages.cancel') }}</a>
                    <button type="submit" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium rounded-md">
                        {{ __('site.submit_report') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
