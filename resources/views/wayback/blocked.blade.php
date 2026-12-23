<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    @include('wayback._head')
    <title>{{ $page->host }} – Wolffiles Wayback</title>
    <meta name="robots" content="noindex">
</head>
<body>
<header><div class="wrap">
    <a href="{{ \App\Services\Wayback\WaybackUrl::home() }}"><strong style="color:#fff;font-size:18px">Wolffiles Wayback</strong></a>
    <span class="tag"><a href="https://wolffiles.eu">wolffiles.eu</a></span>
</div></header>
<main class="wrap">
    <h1>{{ __('wayback.blocked_title') }}</h1>
    <p class="lead">{{ __('wayback.blocked_text', ['path' => $page->host . $page->path]) }}</p>
    <p><a href="{{ \App\Services\Wayback\WaybackUrl::to($page->site->domain) }}">{{ __('wayback.start') }}</a></p>
</main>
</body>
</html>
