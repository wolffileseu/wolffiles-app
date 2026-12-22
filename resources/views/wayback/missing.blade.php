<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    @include('wayback._head')
    <title>{{ $host }} – Wolffiles Wayback</title>
    <meta name="robots" content="noindex">
</head>
<body>
<header><div class="wrap">
    <a href="{{ \App\Services\Wayback\WaybackUrl::base() }}/"><strong style="color:#fff;font-size:18px">Wolffiles Wayback</strong></a>
    <span class="tag"><a href="https://wolffiles.eu">wolffiles.eu</a></span>
</div></header>
<main class="wrap">
    <h1>{{ $site->title ?: $site->domain }}</h1>
    <p class="lead">
        {{ __('This page (:path) is not in our archive.', ['path' => $host . $path]) }}
        <a href="https://web.archive.org/web/*/{{ $host . $path }}" target="_blank" rel="noopener">{{ __('Try archive.org') }}</a>
    </p>
    @if ($pages->isNotEmpty())
        <h2>{{ __('Archived pages of :domain', ['domain' => $site->domain]) }}</h2>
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
        <p class="muted">{{ __('This website is still being archived. Please check back later.') }}</p>
    @endif
</main>
</body>
</html>
