@php
    $size = isset($state['size']) ? number_format($state['size'] / 1024 ** 3, 1, ',', '.') . ' GB' : null;
    $built = isset($state['built_at']) ? \Illuminate\Support\Carbon::parse($state['built_at'])->timezone(config('app.timezone')) : null;
@endphp
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Wolffiles.eu – {{ __('site.full_archive') }}</title>
    @include('partials.favicon')
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
               background: #111827; color: #e5e7eb; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; }
        .card { background: #1f2937; border: 1px solid #374151; border-radius: 12px; padding: 2rem; max-width: 34rem; width: calc(100% - 2rem); }
        img { height: 48px; display: block; margin-bottom: 1.25rem; }
        h1 { font-size: 1.4rem; margin: 0 0 .5rem; color: #fff; }
        p { color: #9ca3af; line-height: 1.5; margin: .5rem 0; }
        dl { display: grid; grid-template-columns: auto 1fr; gap: .4rem 1rem; margin: 1.25rem 0; }
        dt { color: #9ca3af; } dd { margin: 0; color: #f3f4f6; font-weight: 600; }
        .btn { display: inline-block; background: #f59e0b; color: #111827; font-weight: 700; padding: .8rem 1.4rem;
               border-radius: 8px; text-decoration: none; margin-top: .5rem; }
        .btn:hover { background: #fbbf24; }
        .note { font-size: .85rem; margin-top: 1.25rem; }
        .warn { color: #fbbf24; }
    </style>
</head>
<body>
<div class="card">
    <img src="{{ asset('images/wolffiles_logo.png') }}" alt="Wolffiles.eu">
    <h1>{{ __('site.full_archive') }}</h1>
    <p>{{ __('site.all_approved_files_from_wolffiles_eu_in_one_zip') }} <code>_index.csv</code> {{ __('site.in_the_archive') }}</p>

    @if (!empty($state['key']))
        <dl>
            <dt>{{ __('site.as_of') }}</dt><dd>{{ $built?->format('d.m.Y H:i') }}</dd>
            <dt>{{ __('messages.files') }}</dt><dd>{{ number_format($state['files'] ?? 0, 0, ',', '.') }}</dd>
            <dt>{{ __('messages.file_size') }}</dt><dd>{{ $size }}</dd>
        </dl>
        <a class="btn" href="{{ route('archive.full.download', ['token' => $token]) }}" rel="nofollow">{{ __('messages.download_export') }}</a>
        <p class="note">{{ __('site.very_large_file_best_loaded_with_a_download') }}</p>
        @if ($building)
            <p class="note warn">{{ __('site.a_new_version_is_being_built_right_now_this') }}</p>
        @endif
    @else
        <p class="warn" style="margin-top:1.25rem">{{ __('site.the_archive_is_being_built_for_the_first_time') }}</p>
    @endif

    <p class="note">{{ __('site.the_archive_is_updated_every_night_at_midnight') }}</p>
</div>
</body>
</html>
