{{-- Name, Beschreibung und Sichtbarkeit; $list ist leer bei einer neuen Liste --}}
<div class="space-y-4">
    <div>
        <label for="list-name" class="block text-sm font-medium text-gray-300 mb-1">{{ __('lists.name') }}</label>
        <input id="list-name" name="name" type="text" required maxlength="{{ \App\Models\FileList::MAX_NAME }}" value="{{ old('name', $list?->name) }}" autocomplete="off"
               @error('name') aria-invalid="true" aria-describedby="list-name-error" @enderror class="w-full rounded-lg border-gray-600 bg-gray-700 px-3 py-2 text-white">
        @error('name')<p id="list-name-error" class="mt-1 text-sm text-red-400">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="list-description" class="block text-sm font-medium text-gray-300 mb-1">{{ __('lists.description') }}</label>
        <textarea id="list-description" name="description" rows="2" maxlength="{{ \App\Models\FileList::MAX_DESCRIPTION }}" class="w-full rounded-lg border-gray-600 bg-gray-700 px-3 py-2 text-white">{{ old('description', $list?->description) }}</textarea>
        @error('description')<p class="mt-1 text-sm text-red-400">{{ $message }}</p>@enderror
    </div>
    <fieldset>
        <legend class="text-sm font-medium text-gray-300 mb-1">{{ __('lists.visibility') }}</legend>
        @foreach(\App\Models\FileList::VISIBILITIES as $visibility)
            <label class="flex items-start gap-3 rounded px-1 py-1.5 cursor-pointer">
                <input type="radio" name="visibility" value="{{ $visibility }}" @checked(old('visibility', $list?->visibility ?? 'private') === $visibility) class="mt-0.5 h-5 w-5 border-gray-500 bg-gray-700 text-amber-600 focus:ring-amber-500">
                <span class="text-sm text-gray-100">@include('frontend.lists._visibility')<span class="block text-xs text-gray-400">{{ __('lists.'.$visibility.'_hint') }}</span></span>
            </label>
        @endforeach
        @if($list)<p class="mt-1 px-1 text-xs text-gray-400">{{ __('lists.address_hint') }}</p>@endif
        @error('visibility')<p class="mt-1 text-sm text-red-400">{{ $message }}</p>@enderror
    </fieldset>
</div>
