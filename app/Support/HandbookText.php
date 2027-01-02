<?php

namespace App\Support;

use App\Filament\Pages\Handbook as HandbookPage;
use Illuminate\Support\Str;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\Extension\TaskList\TaskListExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Node\StringContainerHelper;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;

/**
 * Markdown des Handbuchs sicher in HTML umwandeln: HTML im Text wird nur angezeigt, Bilder kommen nur von der
 * eigenen Website. Kurzschreibweisen: picture:name, handbook:kapitel#stelle, admin:pfad, site:pfad.
 */
class HandbookText
{
    /** @var list<array{level: int, text: string, anchor: string}> */
    public array $headings = [];

    private function __construct(public string $html = '') {}

    public static function from(string $markdown, string $locale): self
    {
        $self = new self;
        $environment = new Environment(['html_input' => 'escape', 'allow_unsafe_links' => false, 'max_nesting_level' => 30]);
        foreach ([new CommonMarkCoreExtension, new TableExtension, new TaskListExtension, new AutolinkExtension] as $extension) {
            $environment->addExtension($extension);
        }
        $environment->addEventListener(DocumentParsedEvent::class, function (DocumentParsedEvent $event) use ($self, $locale) {
            foreach ($event->getDocument()->iterator() as $node) {
                $node instanceof Heading && $self->heading($node);
                $node instanceof Link && self::link($node, $locale);
            }
        });
        $environment->addRenderer(Image::class, new class($locale) implements NodeRendererInterface
        {
            public function __construct(private string $locale) {}

            public function render(Node $node, ChildNodeRendererInterface $childRenderer): HtmlElement|string
            {
                /** @var Image $node */
                return HandbookText::picture($node->getUrl(), StringContainerHelper::getChildText($node), $this->locale);
            }
        }, 10);
        $self->html = (string) (new MarkdownConverter($environment))->convert($markdown);
        // Breite Tabellen scrollen am Handy für sich
        $self->html = str_replace(['<table>', '</table>'], ['<div class="hb-table" tabindex="0"><table>', '</table></div>'], $self->html);

        return $self;
    }

    private function heading(Heading $node): void
    {
        $text = StringContainerHelper::getChildText($node);
        $base = $anchor = Str::slug($text) ?: 'abschnitt';
        for ($i = 2; in_array($anchor, array_column($this->headings, 'anchor'), true); $i++) {
            $anchor = "{$base}-{$i}";
        }
        $node->data->set('attributes/id', $anchor);
        $this->headings[] = ['level' => $node->getLevel(), 'text' => $text, 'anchor' => $anchor];
    }

    private static function link(Link $node, string $locale): void
    {
        $url = $node->getUrl();
        if (preg_match('/^handbook:([a-z-]+)(#[\w-]+)?$/', $url, $m)) {
            $node->setUrl(HandbookPage::url($m[1], $locale).($m[2] ?? ''));
        } elseif (str_starts_with($url, 'admin:')) {
            $node->setUrl(AdminUrl::to(substr($url, 6)));
        } elseif (str_starts_with($url, 'site:')) {
            $node->setUrl(AdminUrl::website(substr($url, 5)));
        } elseif (! preg_match('#^(https?://|mailto:|\#|/(?!/))#i', $url)) {
            $node->setUrl('#');
        }
        if (! str_starts_with($node->getUrl(), '#') && ! str_starts_with($url, 'handbook:')) {
            $node->data->set('attributes/target', '_blank');
            $node->data->set('attributes/rel', 'noopener noreferrer');
        }
    }

    /** Nur Bilder der eigenen Website; fehlt ein Bild in einer Sprache, gilt das englische, sonst bleibt der Text. */
    public static function picture(string $url, string $alt, string $locale): HtmlElement|string
    {
        $path = null;
        if (preg_match('/^picture:([a-z0-9-]+)$/', $url, $m)) {
            $path = collect([$locale, 'en'])->map(fn ($l) => "/images/handbook/{$l}/{$m[1]}.webp")->first(fn ($p) => is_file(public_path($p)));
        } elseif (preg_match('#^/images/[\w/.-]+\.(webp|png|jpe?g|gif)$#i', $url) && ! str_contains($url, '..') && is_file(public_path($url))) {
            $path = $url;
        }
        if (! $path) {
            return new HtmlElement('em', ['class' => 'hb-missing'], e($alt));
        }
        [$width, $height] = @getimagesize(public_path($path)) ?: [null, null];
        $src = $path.'?v='.filemtime(public_path($path));
        $img = new HtmlElement('img', array_filter(['src' => $src, 'alt' => $alt, 'width' => (string) $width, 'height' => (string) $height, 'loading' => 'lazy', 'decoding' => 'async']), '', true);

        return new HtmlElement('a', ['href' => $src, 'class' => 'hb-shot', 'target' => '_blank', 'title' => __('handbook.enlarge', locale: $locale)], $img);
    }

    /** Abschnitte mit reinem Text, für die Suche. @return list<array{heading: string, anchor: string, text: string}> */
    public function sections(): array
    {
        $parts = preg_split('/(?=<h[1-6] id=")/', $this->html) ?: [];
        $out = [];
        foreach ($parts as $part) {
            if (preg_match('/^<h[1-6] id="([^"]*)">(.*?)<\/h[1-6]>(.*)$/s', $part, $m)) {
                $plain = fn (string $html) => Str::squish(html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES));
                $out[] = ['heading' => $plain($m[2]), 'anchor' => $m[1], 'text' => $plain($m[3])];
            }
        }

        return $out;
    }
}
