{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">
    @foreach($urls as $entry)
    <url>
        <loc>{{ $entry['url'] }}</loc>
        @if(isset($entry['lastmod']))
        <lastmod>{{ $entry['lastmod'] }}</lastmod>
        @endif
        @foreach($entry['alternates'] ?? [] as $hreflang => $href)
        <xhtml:link rel="alternate" hreflang="{{ $hreflang }}" href="{{ $href }}"/>
        @endforeach
        <changefreq>{{ $entry['changefreq'] ?? 'monthly' }}</changefreq>
        <priority>{{ $entry['priority'] ?? '0.5' }}</priority>
    </url>
    @endforeach
</urlset>
