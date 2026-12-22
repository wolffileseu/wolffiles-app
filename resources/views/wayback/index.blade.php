<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    @include('wayback._head')
    <title>Wolffiles Wayback – {{ __('Archive of old Wolfenstein websites') }}</title>
    <meta name="description" content="{{ __('Preserved copies of Wolfenstein, Enemy Territory and RtCW community websites that no longer exist.') }}">
</head>
<body>
<header><div class="wrap">
    <a href="https://wolffiles.eu"><img src="https://wolffiles.eu/images/wolffiles_logo.png" alt="Wolffiles.eu" onerror="this.replaceWith('Wolffiles.eu')"></a>
    <strong style="color:#fff;font-size:18px">Wayback</strong>
    <span class="tag"><a href="https://wolffiles.eu">← wolffiles.eu</a></span>
</div></header>

<main class="wrap">
    <h1>{{ __('Wolfenstein websites – preserved forever') }}</h1>
    <p class="lead">{{ __('Many mod, clan and community sites from the Wolfenstein, Enemy Territory and RtCW era are gone. Wolffiles keeps copies of them here – including the files they offered.') }}</p>

    <form class="search" method="get" action="{{ \App\Services\Wayback\WaybackUrl::base() }}/">
        <input type="search" name="q" value="{{ $q }}" placeholder="{{ __('Search page titles and addresses, e.g. noquarter, shrubbot, mapping …') }}" autofocus>
        <button type="submit">{{ __('Search') }}</button>
    </form>

    @if ($q !== '')
        <h2>{{ __(':n results for ":q"', ['n' => $results->count(), 'q' => $q]) }}</h2>
        @if ($results->isEmpty())
            <p class="muted">{{ __('Nothing found.') }}</p>
        @else
            <ul class="list">
                @foreach ($results as $r)
                    <li>
                        <a href="{{ \App\Services\Wayback\WaybackUrl::to($r->host, $r->path) }}">{{ $r->title ?: basename(parse_url($r->path, PHP_URL_PATH) ?: '/') ?: $r->host }}</a>
                        <span class="muted">{{ $r->capturedAt()->format('Y') }}</span>
                        <span class="p">{{ $r->host }}{{ $r->path }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    @endif

    <h2>{{ __('Archived websites') }} <span class="muted">({{ $sites->count() }})</span></h2>
    @if ($sites->isEmpty())
        <p class="muted">{{ __('The first websites are being archived right now.') }}</p>
    @else
        <div class="grid">
            @foreach ($sites as $s)
                <a class="card" href="{{ $s->url() }}">
                    <div class="d">{{ $s->domain }}</div>
                    <div class="t">{{ $s->title }}</div>
                    <div class="m">
                        @if ($s->years())<span>{{ $s->years() }}</span>@endif
                        <span>{{ __(':n pages & files', ['n' => number_format($s->pages_done, 0, ',', '.')]) }}</span>
                    </div>
                </a>
            @endforeach
        </div>
    @endif

    <footer>
        {{ __('Copies are based on the Internet Archive (web.archive.org) and our own backups. Are you the owner of one of these sites and want it removed?') }}
        <a href="https://wolffiles.eu/contact">{{ __('Contact us') }}</a>.
    </footer>
</main>
</body>
</html>
