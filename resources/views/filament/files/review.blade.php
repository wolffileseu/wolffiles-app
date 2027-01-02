{{-- Alles zum Prüfen eines Uploads auf einen Blick; ändert nichts --}}
@php
    $similar = \App\Support\FileReview::similar($file);
    $contents = \App\Support\FileReview::contents($file);
    $h = 'font-size:.95rem;font-weight:600;margin:1.25rem 0 .4rem';
    $box = 'border-radius:.5rem;background:rgba(127,127,127,.12);padding:.6rem .9rem;font-size:.85rem;line-height:1.5';
    $warn = 'border-left:4px solid rgb(249,115,22);background:rgba(249,115,22,.12);border-radius:.5rem;padding:.6rem .9rem;font-size:.875rem;margin-top:.6rem';
@endphp
<div>
    @include('filament.files.virus-state')

    <div style="{{ $box }};margin-top:.75rem" data-review="facts">
        <strong style="word-break:break-all">{{ $file->file_name }}</strong> · {{ $file->file_size_formatted }}
        <div>{{ collect([$file->game, $file->category?->parent?->name, $file->category?->name, $file->map_name, $file->version, $file->original_author])->filter()->implode(' · ') }}</div>
        @if (\App\Support\FileReview::virusState($file) !== 'found' && $file->file_path)
            <a href="{{ \App\Support\AdminUrl::website(route('admin.file-check.download', $file->id, absolute: false)) }}" data-review="download"
               style="display:inline-block;margin-top:.4rem;text-decoration:underline;font-weight:600">{{ __('review.download') }}</a>
        @endif
    </div>

    <h3 style="{{ $h }}">{{ __('review.same_name') }}</h3>
    <div style="{{ $box }}" data-review="similar">
        @forelse ($similar as $other)
            <div>
                <a href="{{ \App\Filament\Resources\FileResource::getUrl('edit', ['record' => $other]) }}" target="_blank" style="text-decoration:underline">#{{ $other->id }} {{ $other->display_title }}</a>
                <span style="opacity:.7;word-break:break-all">{{ $other->file_name }}</span>
                @if ($other->same_file)<strong style="color:rgb(244,63,94)">{{ __('review.duplicates') }}</strong>@endif
            </div>
        @empty
            {{ __('review.no_duplicates') }}
        @endforelse
    </div>

    <h3 style="{{ $h }}">{{ __('review.contents', ['count' => $contents['count']]) }}</h3>
    @if ($contents['groups'])
        <div style="{{ $box }};max-height:18rem;overflow:auto;font-family:ui-monospace,monospace;font-size:.78rem" data-review="contents" tabindex="0">
            @foreach ($contents['groups'] as $name => $files)
                @if ($name !== '')<div style="margin-top:.5rem;font-weight:700;word-break:break-all">{{ $name }}</div>@endif
                @foreach (array_slice((array) $files, 0, 300) as $f)
                    <div style="display:flex;justify-content:space-between;gap:1rem;{{ $name !== '' ? 'padding-left:1rem' : '' }}">
                        <span style="word-break:break-all">{{ $f['name'] ?? '' }}</span>
                        <span style="opacity:.6;white-space:nowrap">{{ \Illuminate\Support\Number::fileSize((int) ($f['size'] ?? 0)) }}</span>
                    </div>
                @endforeach
                @if (count((array) $files) > 300)<div style="opacity:.7">{{ __('review.contents_more', ['count' => count((array) $files) - 300]) }}</div>@endif
            @endforeach
        </div>
    @else
        <div style="{{ $box }}" data-review="contents">{{ __('review.contents_none') }}</div>
    @endif
    @if ($contents['programs'])
        <div style="{{ $warn }}"><strong>{{ __('review.programs', ['names' => implode(', ', array_slice($contents['programs'], 0, 8))]) }}</strong><br>{{ __('review.programs_do') }}</div>
    @endif
    @if ($contents['originals'])
        <div style="{{ $warn }}"><strong>{{ __('review.originals', ['names' => implode(', ', array_slice($contents['originals'], 0, 8))]) }}</strong><br>{{ __('review.originals_do') }}</div>
    @endif

    <h3 style="{{ $h }}">{{ __('review.readme') }}</h3>
    <div style="{{ $box }};max-height:14rem;overflow:auto;white-space:pre-wrap;word-break:break-word" data-review="readme" tabindex="0">{{ filled($file->readme_content) ? $file->readme_content : __('review.no_readme') }}</div>
    @if (\App\Services\ReadmeCandidateService::supports($file->file_extension))
        <a href="{{ \App\Support\AdminUrl::website(route('files.readme.edit', $file, absolute: false)) }}" target="_blank" style="display:inline-block;margin-top:.4rem;font-size:.85rem;text-decoration:underline">{{ __('review.choose_readme') }}</a>
    @endif

    <h3 style="{{ $h }}">{{ __('review.pictures') }}</h3>
    <div data-review="pictures" style="display:flex;flex-wrap:wrap;gap:.5rem">
        @forelse ($file->screenshots as $shot)
            <a href="{{ $shot->url }}" target="_blank" rel="noopener"><img src="{{ $shot->thumbnail_url }}" alt="#{{ $shot->id }}" loading="lazy" style="width:150px;height:94px;object-fit:cover;border-radius:.4rem"></a>
        @empty
            <div style="{{ $box }};width:100%">{{ __('review.no_pictures') }}</div>
        @endforelse
    </div>
</div>
