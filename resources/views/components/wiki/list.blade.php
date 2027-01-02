{{-- Artikel als Karten: Titel und Kurztext in der Sprache des Besuchers --}}
@props(['articles', 'category' => false])

<ul class="wiki-cards">
    @foreach($articles as $a)
        @php $text = $a->textFor(); @endphp
        <li>
            <a href="{{ route('wiki.show', $a->slug) }}" @if($text->locale !== app()->getLocale()) lang="{{ $text->locale }}" @endif>
                <strong>{{ $text->title }}</strong>
                <span>{{ Str::limit($text->summary(), 160) }}</span>
                @if($category && $a->category)<small>{{ $a->category->localized_name }}</small>@endif
            </a>
        </li>
    @endforeach
</ul>
