{{-- Kopfangaben für Suchmaschinen und geteilte Links; $head kommt aus SeoService::resolve() --}}
<title>{{ $head['title'] }}</title>
@if($head['description'])
    <meta name="description" content="{{ $head['description'] }}">
@endif
@if($head['robots'])
    <meta name="robots" content="{{ $head['robots'] }}">
@endif
@if($head['canonical'])
    <link rel="canonical" href="{{ $head['canonical'] }}">
@endif
@foreach($head['alternates'] as $hreflang => $href)
    <link rel="alternate" hreflang="{{ $hreflang }}" href="{{ $href }}">
@endforeach
@foreach($head['verification'] as $name => $value)
    <meta name="{{ $name }}" content="{{ $value }}">
@endforeach

<meta property="og:site_name" content="Wolffiles.eu">
<meta property="og:type" content="{{ $head['og:type'] }}">
<meta property="og:locale" content="{{ $head['og:locale'] }}">
<meta property="og:title" content="{{ $head['og:title'] }}">
@if($head['description'])
    <meta property="og:description" content="{{ $head['description'] }}">
@endif
@if($head['canonical'])
    <meta property="og:url" content="{{ $head['canonical'] }}">
@endif
@if($head['image'])
    <meta property="og:image" content="{{ $head['image'] }}">
    <meta property="og:image:alt" content="{{ $head['image:alt'] }}">
@endif

<meta name="twitter:card" content="{{ $head['image'] ? 'summary_large_image' : 'summary' }}">
<meta name="twitter:site" content="@wolffiles">
<meta name="twitter:title" content="{{ $head['og:title'] }}">
@if($head['description'])
    <meta name="twitter:description" content="{{ $head['description'] }}">
@endif
@if($head['image'])
    <meta name="twitter:image" content="{{ $head['image'] }}">
@endif

@foreach($head['schema'] as $schema)
    <script type="application/ld+json">{!! \App\Support\StructuredData::json($schema) !!}</script>
@endforeach
