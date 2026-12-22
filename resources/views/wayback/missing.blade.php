<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    @include('wayback._head')
    <title>{{ $host }} – Wolffiles Wayback</title>
    <meta name="robots" content="noindex">
</head>
<body>
<header><div class="wrap">
    <a href="{{ \App\Services\Wayback\WaybackUrl::home() }}"><strong style="color:#fff;font-size:18px">Wolffiles Wayback</strong></a>
    <span class="tag"><a href="https://wolffiles.eu">wolffiles.eu</a></span>
</div></header>
<main class="wrap">
    <h1>{{ $site->title ?: $site->domain }}</h1>
    <p class="lead">
        {{ __('wayback.missing', ['path' => $host . $path]) }}
        <a href="https://web.archive.org/web/*/{{ $host . $path }}" target="_blank" rel="noopener">{{ __('wayback.try_archive') }}</a>
    </p>
    @if ($pages->isNotEmpty())
        <h2>{{ __('wayback.site_pages', ['domain' => $site->domain]) }}</h2>
        <ul class="list">
            @foreach ($pages as $p)
                <li>
                    <a href="{{ \App\Services\Wayback\WaybackUrl::to($p->host, $p->path) }}">{{ $p->title ?: $p->path }}</a>
                    <span class="muted">{{ $p->capturedAt()->format('Y') }}</span>
                    <span class="p">{{ $p->host }}{{ $p->path }}</span>
                </li>
            @endforeach
        </ul>
    @else
        <p class="muted">{{ __('wayback.still_running') }}</p>
    @endif
</main>
</body>
</html>
