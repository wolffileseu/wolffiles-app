<?php

namespace App\Services\Wiki;

use Illuminate\Support\Facades\Storage;
use Throwable;
use Illuminate\Support\Str;

class WikitextParser
{
    private string $locale;
    private ?int $articleId;
    private string $namespace;

    private array $stash = [];
    private int $stashCounter = 0;

    private ParseResult $result;

    public function __construct(string $locale = 'en', ?int $articleId = null, string $namespace = 'main')
    {
        $this->locale       = $locale;
        $this->articleId    = $articleId;
        $this->namespace    = $namespace;
    }

    public static function make(array $context = []): self
    {
        return new self(
            $context['locale']       ?? 'en',
            $context['article_id']   ?? null,
            $context['namespace']    ?? 'main',
        );
    }

    public function parse(string $wikitext): ParseResult
    {
        $this->result       = new ParseResult();
        $this->stash        = [];
        $this->stashCounter = 0;

        if (trim($wikitext) === '') {
            $this->result->html = '';
            return $this->result;
        }

        // \x01 bis \x03 sind unsere eigenen Platzhalter und haben in der Eingabe nichts zu suchen
        $text = str_replace(["\r\n", "\r", "\x01", "\x02", "\x03"], ["\n", "\n", '', '', ''], $wikitext);

        $text = $this->extractMagicWords($text);

        if ($redirect = $this->detectRedirect($text)) {
            $this->result->redirectTo = $redirect;
            $this->result->html = '<div class="wiki-redirect-notice">Redirect: '
                . htmlspecialchars($redirect, ENT_QUOTES, 'UTF-8') . '</div>';
            return $this->result;
        }

        $text = $this->stashNowiki($text);
        $text = $this->stashRefs($text);
        $text = $this->stashCodeFences($text);
        $text = $this->stashInlineCode($text);

        $text = $this->stashEmphasis($text);

        $text = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $text = $this->parseTables($text);
        $text = $this->parseHeadings($text);
        $text = $this->parseLists($text);
        $text = $this->parseHorizontalRules($text);
        $text = $this->parseFiles($text);
        $text = $this->parseInline($text);
        $text = $this->parseTemplates($text);
        $text = $this->parseCategories($text);
        $text = $this->wrapParagraphs($text);
        $text = $this->unstash($text);
        $text = $this->unstashEmphasis($text);
        $text = $this->appendFootnotes($text);
        $text = $this->insertToc($text);

        $this->result->html = $text;
        return $this->result;
    }

    /** Die ersten Sätze des Fließtexts, höchstens 200 Zeichen; ohne Inhaltsverzeichnis, Tabellen und Code. */
    public static function excerpt(string $html): string
    {
        preg_match_all('~<p>(.*?)</p>~s', $html, $m);
        // Nur eine Liste: dann deren Einträge
        $parts = trim(strip_tags(implode('', $m[1]))) !== '' ? $m[1] : (preg_match_all('~<li>(.*?)</li>~s', $html, $li) ? [implode(', ', $li[1])] : []);
        $text = html_entity_decode(strip_tags(preg_replace('~<sup.*?</sup>~s', '', implode(' ', $parts))), ENT_QUOTES, 'UTF-8');

        return Str::limit(trim(preg_replace('/\s+/u', ' ', $text)), 197, '…', true);
    }

    private function extractMagicWords(string $text): string
    {
        if (strpos($text, '__NOTOC__') !== false) {
            $this->result->suppressToc = true;
            $text = str_replace('__NOTOC__', '', $text);
        }
        if (strpos($text, '__FORCETOC__') !== false) {
            $this->result->forceToc = true;
            $text = str_replace('__FORCETOC__', '', $text);
        }
        if (strpos($text, '__TOC__') !== false) {
            $this->result->hasInlineToc = true;
            $text = str_replace('__TOC__', "\x02TOCMARK\x02", $text);
        }
        return $text;
    }

    private function detectRedirect(string $text): ?string
    {
        if (preg_match('/^\s*#REDIRECT\s*\[\[([^\]\|]+)(?:\|[^\]]*)?\]\]/i', $text, $m)) {
            return trim($m[1]);
        }
        return null;
    }

    /**
     * Fertiges HTML gegen einen Platzhalter tauschen, damit spätere Schritte nichts mehr darin ersetzen.
     * $inline: steht im Fließtext; sonst ein eigener Block ohne <p> darum.
     */
    private function stash(string $content, string $tag = 'STASH', bool $inline = false): string
    {
        $mark = $inline ? "\x03" : "\x01";
        $token = $mark . $tag . '_' . (++$this->stashCounter) . $mark;
        $this->stash[$token] = $content;
        return $token;
    }

    /** Schon maskierter Text als Wert eines Attributs: ohne Platzhalter, genau einmal maskiert. */
    private function attr(string $text): string
    {
        $text = preg_replace('/\x01[^\x01]*\x01|\x02[^\x02]*\x02|\x03[^\x03]*\x03/', '', $text);

        return htmlspecialchars(html_entity_decode($text, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');
    }

    private function label(string $key): string
    {
        return htmlspecialchars(__('wiki.' . $key, [], $this->locale), ENT_QUOTES, 'UTF-8');
    }

    private function stashNowiki(string $text): string
    {
        return preg_replace_callback('/<nowiki>(.*?)<\/nowiki>/is', function ($m) {
            return $this->stash(htmlspecialchars($m[1], ENT_QUOTES, 'UTF-8'), 'NOWIKI', true);
        }, $text);
    }

    private function stashRefs(string $text): string
    {
        return preg_replace_callback('/<ref(?:\s+name="([^"]*)")?\s*>(.*?)<\/ref>/is', function ($m) {
            $content = trim($m[2]);
            $idx = count($this->result->footnotes);
            $this->result->footnotes[$idx] = $content;
            $n = $idx + 1;
            $sup = '<sup class="wiki-ref"><a href="#wiki-fn-' . $n . '" id="wiki-fnref-' . $n . '">[' . $n . ']</a></sup>';
            return $this->stash($sup, 'REF', true);
        }, $text);
    }

    private function stashCodeFences(string $text): string
    {
        return preg_replace_callback('/^```([a-zA-Z0-9_-]*)[ \t]*\n(.*?)\n```[ \t]*$/ms', function ($m) {
            $lang = $m[1] !== '' ? ' class="language-' . htmlspecialchars($m[1], ENT_QUOTES, 'UTF-8') . '"' : '';
            $body = htmlspecialchars($m[2], ENT_QUOTES, 'UTF-8');
            return $this->stash('<pre class="wiki-code"><code' . $lang . '>' . $body . '</code></pre>', 'CODE');
        }, $text);
    }

    /** <code>…</code> im Text, wie es der Knopf im Editor einfügt */
    private function stashInlineCode(string $text): string
    {
        return preg_replace_callback('/<code>([^\n]+?)<\/code>/i', function ($m) {
            return $this->stash('<code class="wiki-inline-code">' . htmlspecialchars($m[1], ENT_QUOTES, 'UTF-8') . '</code>', 'ICODE', true);
        }, $text);
    }

    private function unstash(string $text): string
    {
        for ($i = 0; $i < 20; $i++) {
            $new = strtr($text, $this->stash);
            if ($new === $text) break;
            $text = $new;
        }
        return $text;
    }

    private function parseTables(string $text): string
    {
        $lines = explode("\n", $text);
        $out = [];
        $i = 0;
        $count = count($lines);
        while ($i < $count) {
            $line = $lines[$i];

            // ===== MediaWiki-Tabelle: {| ... |} =====
            if (preg_match('/^\s*\{\|(.*)$/', $line, $tm)) {
                $safeAttrs = $this->tableAttributes(html_entity_decode($tm[1], ENT_QUOTES, 'UTF-8'));

                $i++;
                $rows = [];
                $currentRow = null;

                while ($i < $count) {
                    $l = $lines[$i];

                    if (preg_match('/^\s*\|\}\s*$/', $l)) {
                        if ($currentRow !== null) { $rows[] = $currentRow; }
                        $i++;
                        break;
                    }

                    if (preg_match('/^\s*\|-/', $l)) {
                        if ($currentRow !== null) { $rows[] = $currentRow; }
                        $currentRow = ['cells' => []];
                        $i++;
                        continue;
                    }

                    if (preg_match('/^\s*!(.*)$/', $l, $hm)) {
                        if ($currentRow === null) { $currentRow = ['cells' => []]; }
                        $cells = preg_split('/\s*!!\s*/', $hm[1]);
                        foreach ($cells as $c) {
                            $currentRow['cells'][] = ['text' => trim($c), 'header' => true];
                        }
                        $i++;
                        continue;
                    }

                    if (preg_match('/^\s*\|(.*)$/', $l, $dm)) {
                        if ($currentRow === null) { $currentRow = ['cells' => []]; }
                        $cells = preg_split('/\s*\|\|\s*/', $dm[1]);
                        foreach ($cells as $c) {
                            $currentRow['cells'][] = ['text' => trim($c), 'header' => false];
                        }
                        $i++;
                        continue;
                    }

                    if ($currentRow !== null && !empty($currentRow['cells'])) {
                        $lastIdx = count($currentRow['cells']) - 1;
                        $currentRow['cells'][$lastIdx]['text'] .= "\n" . trim($l);
                    }
                    $i++;
                }

                $html = '<table' . $safeAttrs . '>';
                foreach ($rows as $row) {
                    if (empty($row['cells'])) { continue; }
                    $html .= '<tr>';
                    foreach ($row['cells'] as $cell) {
                        $tag = $cell['header'] ? 'th' : 'td';
                        // Zellinhalt durch Inline-Parsing jagen (Files, Links, Templates, Inline-Formatting)
                        $cellHtml = $cell['text'];
                        $cellHtml = $this->parseFiles($cellHtml);
                        $cellHtml = $this->parseTemplates($cellHtml);
                        $cellHtml = $this->parseInline($cellHtml);
                        $html .= '<' . $tag . '>' . $cellHtml . '</' . $tag . '>';
                    }
                    $html .= '</tr>';
                }
                $html .= '</table>';
                $out[] = $this->stash('<div class="wiki-tablewrap" tabindex="0">' . $html . '</div>', 'TABLE');
                continue;
            }

            // ===== Markdown-Tabelle (Fallback, bestehender Code) =====
            if (preg_match('/^\s*\|.+\|\s*$/', $line)
                && isset($lines[$i + 1])
                && preg_match('/^\s*\|[\s\-:|]+\|\s*$/', $lines[$i + 1])) {
                $headers = $this->splitTableRow($line);
                $i += 2;
                $rows = [];
                while ($i < $count && preg_match('/^\s*\|.+\|\s*$/', $lines[$i])) {
                    $rows[] = $this->splitTableRow($lines[$i]);
                    $i++;
                }
                $html = '<table class="wikitable"><thead><tr>';
                foreach ($headers as $h) {
                    $html .= '<th>' . $this->parseInline($h) . '</th>';
                }
                $html .= '</tr></thead><tbody>';
                foreach ($rows as $r) {
                    $html .= '<tr>';
                    foreach ($r as $c) {
                        $html .= '<td>' . $this->parseInline($c) . '</td>';
                    }
                    $html .= '</tr>';
                }
                $html .= '</tbody></table>';
                $out[] = $this->stash('<div class="wiki-tablewrap" tabindex="0">' . $html . '</div>', 'TABLE');
                continue;
            }

            $out[] = $line;
            $i++;
        }
        return implode("\n", $out);
    }

    /**
     * Von den Angaben hinter {| bleiben nur harmlose: fremde Klassen oder position:fixed
     * könnten sonst die ganze Seite überdecken.
     */
    private function tableAttributes(string $raw): string
    {
        $class = ['wikitable'];
        $style = [];
        preg_match_all('/\b(class|style)\s*=\s*("[^"]*"|\'[^\']*\'|\S+)/i', $raw, $m, PREG_SET_ORDER);
        foreach ($m as [, $name, $value]) {
            $value = trim($value, "\"'");
            if (strtolower($name) === 'class') {
                $class = array_merge($class, preg_grep('/^(?:sortable|wiki-[\w-]+)$/', preg_split('/\s+/', $value)));
                continue;
            }
            foreach (explode(';', $value) as $rule) {
                if (preg_match('/^\s*(width|text-align|background|background-color|color|border|font-size|font-weight)\s*:\s*([\w\s#.,%-]+)$/i', $rule, $r)) {
                    $style[] = strtolower($r[1]) . ':' . trim($r[2]);
                }
            }
        }

        return ' class="' . implode(' ', array_unique($class)) . '"'
            . ($style ? ' style="' . htmlspecialchars(implode(';', $style), ENT_QUOTES, 'UTF-8') . '"' : '');
    }

    private function splitTableRow(string $line): array
    {
        $line = trim($line);
        $line = preg_replace('/^\|/', '', $line);
        $line = preg_replace('/\|$/', '', $line);
        // Nicht an [[Seite|Text]] trennen
        return array_map('trim', preg_split('/\[\[[^\]\n]*\]\](*SKIP)(*F)|\|/', $line));
    }

    private function parseHeadings(string $text): string
    {
        $self = $this;
        $usedAnchors = [];
        $sectionCounter = 0;

        return preg_replace_callback(
            '/^(={1,6})\s*(.+?)\s*\1\s*$/m',
            function ($m) use ($self, &$usedAnchors, &$sectionCounter) {
                $level = strlen($m[1]);
                $text  = trim($m[2]);
                $plainText = $this->headingText($text);

                $baseAnchor = Str::slug($plainText) ?: 'section';
                $anchor = $baseAnchor;
                $n = 2;
                while (in_array($anchor, $usedAnchors, true)) {
                    $anchor = $baseAnchor . '-' . $n++;
                }
                $usedAnchors[] = $anchor;

                $sectionCounter++;
                $self->result->toc[] = [
                    'level'  => $level,
                    'text'   => $plainText,
                    'anchor' => $anchor,
                    'number' => (string) $sectionCounter,
                ];

                return '<h' . $level . ' id="' . $anchor . '" class="wiki-heading">'
                    . '<span class="wiki-headline">' . $text . '</span>'
                    . '</h' . $level . '>';
            },
            $text
        );
    }

    /** Überschrift ohne Auszeichnung für das Inhaltsverzeichnis; bleibt maskiert. */
    private function headingText(string $text): string
    {
        $text = preg_replace('/\[\[(?:[^\]\|]*\|)?([^\]]*)\]\]|\[https?:\/\/\S+\s+([^\]]*)\]/', '$1$2', $text);
        $text = preg_replace_callback('/\x03[^\x03]*\x03/', fn ($m) => strip_tags($this->stash[$m[0]] ?? ''), $text);

        return trim(preg_replace('/\x02[^\x02]*\x02/', '', $text));
    }

    private function parseLists(string $text): string
    {
        $lines = explode("\n", $text);
        $out = [];
        $stack = [];

        $closeAll = function () use (&$stack, &$out) {
            while (!empty($stack)) {
                $top = array_pop($stack);
                $out[] = '</' . $top[0] . '>';
            }
        };

        foreach ($lines as $line) {
            $rawLine = $line;
            if (preg_match('/^([*#:;]+)\s?(.*)$/', $line, $m)) {
                $markers = $m[1];
                $body    = $m[2];
                $depth   = strlen($markers);
                $lastChar = substr($markers, -1);

                $tag = match ($lastChar) {
                    '*'      => 'ul',
                    '#'      => 'ol',
                    ':', ';' => 'dl',
                    default  => 'ul',
                };

                while (count($stack) > $depth) {
                    $top = array_pop($stack);
                    $out[] = '</' . $top[0] . '>';
                }
                while (count($stack) < $depth) {
                    $newTag = $tag;
                    if (count($stack) < $depth - 1) {
                        $charAtPos = $markers[count($stack)] ?? $lastChar;
                        $newTag = match ($charAtPos) {
                            '*'      => 'ul',
                            '#'      => 'ol',
                            ':', ';' => 'dl',
                            default  => 'ul',
                        };
                    }
                    $out[] = '<' . $newTag . ' class="wiki-list">';
                    $stack[] = [$newTag, count($stack) + 1];
                }
                if (!empty($stack) && end($stack)[0] !== $tag) {
                    $top = array_pop($stack);
                    $out[] = '</' . $top[0] . '>';
                    $out[] = '<' . $tag . ' class="wiki-list">';
                    $stack[] = [$tag, $depth];
                }

                if ($lastChar === ';') {
                    if (str_contains($body, ' : ')) {
                        [$term, $def] = explode(' : ', $body, 2);
                        $out[] = '<dt>' . trim($term) . '</dt><dd>' . trim($def) . '</dd>';
                    } else {
                        $out[] = '<dt>' . $body . '</dt>';
                    }
                } elseif ($lastChar === ':') {
                    $out[] = '<dd>' . $body . '</dd>';
                } else {
                    $out[] = '<li>' . $body . '</li>';
                }
            } else {
                $closeAll();
                $out[] = $rawLine;
            }
        }
        $closeAll();
        return implode("\n", $out);
    }

    private function parseHorizontalRules(string $text): string
    {
        return preg_replace('/^----+\s*$/m', '<hr class="wiki-hr">', $text);
    }

    private function parseInline(string $text): string
    {
        $text = preg_replace_callback('/\[\[([^\]\n\|]+)(?:\|([^\]\n]+))?\]\]/', function ($m) {
            $target  = trim($m[1]);
            $display = isset($m[2]) ? trim($m[2]) : null;

            if (preg_match('/^Category:(.+)$/i', $target, $cm)) {
                $catSlug = Str::slug(trim($cm[1]));
                $this->result->categories[] = $catSlug;
                return '';
            }

            if (preg_match('/^(?:File|Datei|Bild):(.+)$/i', $target)) {
                return '[[' . $target . ($display ? '|' . $display : '') . ']]';
            }

            $ns = 'main';
            $slug = $target;
            if (preg_match('/^([A-Za-z][A-Za-z0-9_]+):(.+)$/', $target, $nm)) {
                $candidateNs = strtolower($nm[1]);
                if (in_array($candidateNs, ['help', 'template', 'talk'], true)) {
                    $ns   = $candidateNs;
                    $slug = trim($nm[2]);
                }
            }

            // [[seite#abschnitt|Text]] und [[#abschnitt|Text]]
            [$page, $anchor] = array_pad(explode('#', html_entity_decode($slug, ENT_QUOTES, 'UTF-8'), 2), 2, '');
            $slugified = Str::slug($page);
            $anchor = $anchor !== '' ? '#' . Str::slug($anchor) : '';
            $title = $display ?: ltrim($slug, '#');
            if ($slugified === '') {
                return $anchor === '' ? $title : $this->stash('<a href="' . $anchor . '">' . $title . '</a>', 'LINK', true);
            }

            $this->result->links[] = [
                'namespace' => $ns,
                'slug'      => $slugified,
                'title'     => $slug,
            ];

            // Ob es die Seite gibt, entscheidet erst WikiHtml::present() beim Anzeigen
            $url = '/wiki/' . ($ns !== 'main' ? $ns . ':' : '') . $slugified . $anchor;

            return $this->stash('<a href="' . $url . '" class="wikilink">' . $title . '</a>', 'LINK', true);
        }, $text);

        $text = preg_replace_callback('/\[((?:https?|ftp):\/\/[^\s\]]+)\s+([^\]]+)\]/', function ($m) {
            return $this->stash('<a href="' . $this->attr($m[1])
                . '" class="external" rel="nofollow noopener" target="_blank">'
                . $m[2] . '</a>', 'LINK', true);
        }, $text);

        $extCounter = 0;
        $text = preg_replace_callback('/\[((?:https?|ftp):\/\/[^\s\]]+)\]/', function ($m) use (&$extCounter) {
            $extCounter++;
            return $this->stash('<a href="' . $this->attr($m[1])
                . '" class="external external-autonumber" rel="nofollow noopener" target="_blank">['
                . $extCounter . ']</a>', 'LINK', true);
        }, $text);

        // Nackte Adressen; Satzzeichen am Ende gehören nicht dazu
        $text = preg_replace_callback('/(?<!=)https?:\/\/(?:(?!&(?:quot|#039|lt|gt);)[^\s<\x01-\x03])+/', function ($m) {
            $url = preg_replace('/(?:[.,:)\]]|(?<!&amp);)+$/', '', $m[0]);

            return $this->stash('<a href="' . $this->attr($url)
                . '" class="external external-bare" rel="nofollow noopener" target="_blank">'
                . $url . '</a>', 'LINK', true) . substr($m[0], strlen($url));
        }, $text);

        return $text;
    }

    private function parseTemplates(string $text): string
    {
        // ===== Callout-Templates: {{Info|...}}, {{Hinweis|...}}, {{Warnung|...}}, {{Achtung|...}} =====
        // Aliase: Info=Info/Notice/Note, Hinweis=Hinweis/Tipp/Tip, Warnung=Warnung/Warning/Caution, Achtung=Achtung/Danger/Important
        $calloutMap = [
            'info'      => 'info',
            'notice'    => 'info',
            'note'      => 'info',
            'hinweis'   => 'hinweis',
            'tipp'      => 'hinweis',
            'tip'       => 'hinweis',
            'warnung'   => 'warnung',
            'warning'   => 'warnung',
            'caution'   => 'warnung',
            'achtung'   => 'achtung',
            'danger'    => 'achtung',
            'important' => 'achtung',
            'wichtig'   => 'achtung',
        ];
        $text = preg_replace_callback(
            '/\{\{\s*([A-Za-z]+)\s*\|(.+?)\}\}/s',
            function ($m) use ($calloutMap) {
                $name = strtolower(trim($m[1]));
                if (!isset($calloutMap[$name])) {
                    return $m[0]; // unbekanntes Template, durchreichen
                }
                $type = $calloutMap[$name];
                $label = $this->label('callout_' . $type);

                // Inhalt durch Inline-Parser jagen (Files, Links, Bold/Italic)
                $body = trim($m[2]);
                $body = $this->parseFiles($body);
                $body = preg_replace('/\n{2,}/', '<br><br>', $this->parseInline($body));

                return $this->stash(
                    '<div class="wiki-callout wiki-callout-' . $type . '" role="note" aria-label="' . $label . '">'
                    . '<span class="wiki-callout-icon" aria-hidden="true"></span>'
                    . '<div class="wiki-callout-body">' . $body . '</div>'
                    . '</div>',
                    'CALLOUT'
                );
            },
            $text
        );

        return $text;
    }

    private function parseCategories(string $text): string
    {
        $this->result->categories = array_values(array_unique($this->result->categories));
        return $text;
    }

    private function parseFiles(string $text): string
    {
        return preg_replace_callback('/\[\[(?:File|Datei|Bild):([^\]\n\|]+)(?:\|([^\]\n]+))?\]\]/i', function ($m) {
            $path = trim($m[1]);
            $opts = isset($m[2]) ? array_map('trim', explode('|', $m[2])) : [];

            $caption = null;
            $thumb   = false;
            $align   = null;
            $width   = null;
            foreach ($opts as $opt) {
                if ($opt === 'thumb' || $opt === 'thumbnail') { $thumb = true; continue; }
                if (in_array($opt, ['left', 'right', 'center', 'none'], true)) { $align = $opt; continue; }
                if (preg_match('/^(\d+)px$/', $opt, $wm)) { $width = (int)$wm[1]; continue; }
                $caption = $opt;
            }

            $this->result->files[] = ['path' => $path, 'caption' => $caption];

            $url = '/storage/wiki/' . ltrim($path, '/');
            try {
                if (function_exists('config') && config('filesystems.disks.s3')) {
                    $url = Storage::disk('s3')->url('wiki/' . ltrim($path, '/'));
                }
            } catch (Throwable $e) { /* fallback */ }

            $widthAttr = $width ? ' width="' . $width . '"' : '';
            $alignClass = $align ? ' wiki-img-' . $align : '';

            $url = $this->attr($url);
            $img = '<img src="' . $url . '"'
                 . ' alt="' . $this->attr($caption ?? $path) . '"'
                 . $widthAttr . ' class="wiki-img' . $alignClass . '" loading="lazy">';

            if ($thumb || $caption) {
                $cap = $caption ? '<figcaption>' . $caption . '</figcaption>' : '';
                $style = $width ? ' style="--wiki-img:' . $width . 'px"' : '';
                return $this->stash('<figure class="wiki-figure' . $alignClass . '"' . $style . '>'
                    . '<a class="wiki-zoom" href="' . $url . '" target="_blank" rel="noopener">' . $img . '</a>' . $cap . '</figure>', 'FIGURE');
            }
            return $this->stash($img, 'IMG', true);
        }, $text);
    }

    private function wrapParagraphs(string $text): string
    {
        $out = [];
        foreach (preg_split('/\n{2,}/', $text) as $block) {
            if (trim($block) === '') continue;

            $afterBlock = false;
            $lines = [];
            $flush = function () use (&$out, &$lines, &$afterBlock) {
                if ($lines) {
                    // Text direkt unter einer Überschrift oder Liste: Zeilen laufen weiter wie bisher
                    $out[] = '<p>' . implode($afterBlock ? "\n" : "<br>\n", $lines) . '</p>';
                    $lines = [];
                }
            };
            foreach (explode("\n", trim($block)) as $line) {
                if (preg_match('/^\s*(?:<\/?(?:h[1-6]|ul|ol|dl|li|dt|dd|hr)\b|\x01|\x02TOCMARK)/', $line)) {
                    $flush();
                    $out[] = trim($line);
                    $afterBlock = true;
                } elseif (trim($line) !== '') {
                    $lines[] = $line;
                }
            }
            $flush();
        }
        return implode("\n", $out);
    }

    private function appendFootnotes(string $text): string
    {
        if (empty($this->result->footnotes)) {
            return $text;
        }
        $html = '<div class="wiki-footnotes"><ol>';
        foreach ($this->result->footnotes as $i => $note) {
            $n = $i + 1;
            $rendered = $this->stashEmphasis($this->stashInlineCode($note));
            $rendered = $this->parseInline(htmlspecialchars($rendered, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
            $rendered = $this->unstashEmphasis($this->unstash($rendered));
            $html .= '<li id="wiki-fn-' . $n . '">'
                  . $rendered
                  . ' <a href="#wiki-fnref-' . $n . '" class="wiki-fn-back">&#8593;</a>'
                  . '</li>';
        }
        $html .= '</ol></div>';
        return $text . "\n\n" . $html;
    }

    private function insertToc(string $text): string
    {
        if ($this->result->suppressToc) {
            return str_replace("\x02TOCMARK\x02", '', $text);
        }

        $toc = $this->result->toc;
        $shouldRender = $this->result->forceToc
                     || $this->result->hasInlineToc
                     || count($toc) >= 4;

        if (!$shouldRender || empty($toc)) {
            return str_replace("\x02TOCMARK\x02", '', $text);
        }

        $html = '<div class="wiki-toc" id="toc"><div class="wiki-toc-title">' . $this->label('toc') . '</div><ul>';
        foreach ($toc as $i => $entry) {
            $indent = str_repeat('&nbsp;&nbsp;', max(0, $entry['level'] - 1));
            $html .= '<li class="wiki-toc-l' . $entry['level'] . '">'
                  . $indent
                  . '<a href="#' . htmlspecialchars($entry['anchor'], ENT_QUOTES, 'UTF-8') . '">'
                  . '<span class="wiki-toc-num">' . $entry['number'] . '</span> '
                  . $entry['text'] // schon maskiert
                  . '</a></li>';
        }
        $html .= '</ul></div>';

        if ($this->result->hasInlineToc) {
            return str_replace("\x02TOCMARK\x02", $html, $text);
        }

        return preg_replace_callback('/<h[1-6][^>]*>/', fn ($m) => $html . "\n" . $m[0], $text, 1);
    }

    private function stashEmphasis(string $text): string
    {
        $text = preg_replace_callback("/'''''(.+?)'''''/s", function ($m) {
            return "\x02EM5OPEN\x02" . $m[1] . "\x02EM5CLOSE\x02";
        }, $text);
        $text = preg_replace_callback("/'''(.+?)'''/s", function ($m) {
            return "\x02EM3OPEN\x02" . $m[1] . "\x02EM3CLOSE\x02";
        }, $text);
        $text = preg_replace_callback("/''(.+?)''/s", function ($m) {
            return "\x02EM2OPEN\x02" . $m[1] . "\x02EM2CLOSE\x02";
        }, $text);
        return $text;
    }

    private function unstashEmphasis(string $text): string
    {
        $text = str_replace(
            ["\x02EM5OPEN\x02", "\x02EM5CLOSE\x02"],
            ['<strong><em>', '</em></strong>'],
            $text
        );
        $text = str_replace(
            ["\x02EM3OPEN\x02", "\x02EM3CLOSE\x02"],
            ['<strong>', '</strong>'],
            $text
        );
        $text = str_replace(
            ["\x02EM2OPEN\x02", "\x02EM2CLOSE\x02"],
            ['<em>', '</em>'],
            $text
        );
        return $text;
    }
}
