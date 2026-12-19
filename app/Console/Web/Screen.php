<?php

declare(strict_types=1);

namespace App\Console\Web;

use Illuminate\Support\HtmlString;

/**
 * Collects the output of a console command as terminal-safe HTML.
 *
 * Colour classes match the VGA palette defined in the Blade view:
 *   a  light grey (default)   d  dark grey     W  white
 *   Y  yellow                 C  light cyan    G  light green
 *   R  light red              B  light blue    M  light magenta
 */
final class Screen
{
    /** @var list<string> */
    private array $lines = [];

    private ?array $meta = null;

    public static function make(): self
    {
        return new self();
    }

    /** Raw HTML line. Only pass markup you built yourself. */
    public function raw(string $html): self
    {
        $this->lines[] = $html;

        return $this;
    }

    /** Escaped text line, optionally in a colour class. */
    public function line(string $text = '', ?string $class = null): self
    {
        $html = e($text);

        return $this->raw($class ? sprintf('<span class="%s">%s</span>', $class, $html) : $html);
    }

    public function blank(int $count = 1): self
    {
        for ($i = 0; $i < $count; $i++) {
            $this->raw('');
        }

        return $this;
    }

    public function head(string $text): self
    {
        return $this->line($text, 'W');
    }

    public function hint(string $text): self
    {
        return $this->line($text, 'd');
    }

    public function warn(string $text): self
    {
        return $this->line($text, 'Y');
    }

    public function error(string $text): self
    {
        return $this->line($text, 'R');
    }

    public function link(string $url, ?string $label = null): self
    {
        return $this->raw(sprintf(
            '<a href="%s" rel="noopener" target="_blank">%s</a>',
            e($url),
            e($label ?? $url)
        ));
    }

    /** Colour a fragment without emitting a whole line. */
    public static function c(string $class, string $text): string
    {
        return sprintf('<span class="%s">%s</span>', $class, e($text));
    }

    public static function pad(string $text, int $width): string
    {
        return mb_substr(str_pad($text, $width), 0, $width);
    }

    public static function lpad(string $text, int $width): string
    {
        return mb_substr(str_pad($text, $width, ' ', STR_PAD_LEFT), -$width);
    }

    /**
     * Blue MS-DOS Editor style panel.
     *
     * @param  list<string>  $rows  HTML rows, each padded to $width visible characters
     */
    public function panel(string $title, array $rows, int $width = 66): self
    {
        $label = ' '.$title.' ';
        $top = '╔'.$label.str_repeat('═', max(0, $width - mb_strlen($label))).'╗';
        $bottom = '╚'.str_repeat('═', $width).'╝';

        $html = '<span class="hd">'.e($top).'</span>'."\n";
        foreach ($rows as $row) {
            $html .= '║'.$row.'║'."\n";
        }
        $html .= '<span class="hd">'.e($bottom).'</span>';

        return $this->raw('<div class="panel">'.$html.'</div>');
    }

    /** Extra payload for the client, e.g. ['clear' => true]. */
    public function meta(array $meta): self
    {
        $this->meta = array_merge($this->meta ?? [], $meta);

        return $this;
    }

    public function getMeta(): ?array
    {
        return $this->meta;
    }

    public function isEmpty(): bool
    {
        return $this->lines === [];
    }

    public function render(): HtmlString
    {
        return new HtmlString(implode("\n", array_map(
            static fn (string $line): string => '<div>'.($line === '' ? '&nbsp;' : $line).'</div>',
            $this->lines
        )));
    }

    public function __toString(): string
    {
        return (string) $this->render();
    }
}
