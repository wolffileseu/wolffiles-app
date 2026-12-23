<?php

namespace App\Services\Wayback;

use App\Models\WaybackPage;

/**
 * Schreibt Links in archivierten Seiten so um, dass man im Archiv bleibt,
 * und fügt den Hinweis-Balken ein.
 */
class HtmlRewriter
{
    /** @param string[] $hosts alle archivierten Hosts */
    public function __construct(private array $hosts) {}

    public function html(string $html, WaybackPage $page): string
    {
        $html = $this->rewrite($html, $page->host);

        $banner = $this->banner($page);
        if (preg_match('/<body\b[^>]*>/i', $html, $m, PREG_OFFSET_CAPTURE)) {
            $pos = $m[0][1] + strlen($m[0][0]);

            return substr($html, 0, $pos) . $banner . substr($html, $pos);
        }
        if (preg_match('/<frameset\b/i', $html)) {
            return $html; // Framesets: kein Platz für den Balken
        }

        return $banner . $html;
    }

    public function css(string $css, string $host): string
    {
        return $this->rewriteCss($css, $host);
    }

    public function rewrite(string $html, string $host): string
    {
        // Attribute mit Adressen
        $html = preg_replace_callback(
            '/(\b(?:href|src|action|background|lowsrc|data|codebase|poster)\s*=\s*)(["\']?)([^"\'\s>]*)\2/i',
            fn ($m) => $m[1] . $m[2] . $this->url(html_entity_decode($m[3], ENT_QUOTES), $host, true) . $m[2],
            $html
        );
        // <meta http-equiv="refresh" content="0; url=...">
        $html = preg_replace_callback(
            '/(content\s*=\s*["\']\s*\d+\s*;\s*url\s*=\s*)([^"\']+)/i',
            fn ($m) => $m[1] . $this->url(trim($m[2]), $host, true),
            $html
        );
        // Inline-CSS / <style>
        $html = $this->rewriteCss($html, $host);
        // Absolute Adressen in Skripten (window.location = "http://...")
        $html = preg_replace_callback(
            '#(["\'])(https?:)?//(?:www\d?\.)?(' . $this->hostPattern() . ')(?::\d+)?(/[^"\']*)?\1#i',
            fn ($m) => $m[1] . WaybackUrl::to(strtolower($m[3]), $m[4] ?? '/') . $m[1],
            $html
        );

        return $html;
    }

    private function rewriteCss(string $css, string $host): string
    {
        $css = preg_replace_callback(
            '/url\(\s*(["\']?)([^"\')]+)\1\s*\)/i',
            fn ($m) => 'url(' . $m[1] . $this->url($m[2], $host, false) . $m[1] . ')',
            $css
        );

        // @import "datei.css" (ohne url())
        return preg_replace_callback(
            '/(@import\s+)(["\'])([^"\']+)\2/i',
            fn ($m) => $m[1] . $m[2] . $this->url($m[3], $host, false) . $m[2],
            $css
        );
    }

    private function hostPattern(): string
    {
        static $cache = [];
        $key = implode(',', $this->hosts);

        return $cache[$key] ??= implode('|', array_map(fn ($h) => preg_quote($h, '#'), $this->hosts ?: ['-']));
    }

    /** Einzelne Adresse umschreiben. */
    public function url(string $url, string $host, bool $escape): string
    {
        $u = trim($url);
        $out = $u;
        if ($u === '' || $u[0] === '#' || preg_match('/^(javascript|mailto|data|about|tel|irc|news|ftp):/i', $u)) {
            $out = $u;
        } elseif (preg_match('#^(?:https?:)?//([^/?\#:]+)(?::\d+)?(.*)$#i', $u, $m)) {
            $h = WaybackUrl::cleanDomain($m[1]);
            $out = in_array($h, $this->hosts, true) ? WaybackUrl::to($h, $m[2] === '' ? '/' : $m[2]) : $u;
        } elseif ($u[0] === '/') {
            $out = WaybackUrl::to($host, $u);
        }

        return $escape ? htmlspecialchars($out, ENT_QUOTES, 'UTF-8', false) : $out;
    }

    private function banner(WaybackPage $page): string
    {
        $e = fn ($s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8');
        // Nur ASCII + Entities: der Balken muss in jeder Zeichenkodierung der Altseite funktionieren
        $a = fn ($s) => mb_encode_numericentity($e($s), [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8');
        $date = $page->capturedAt()->format('d.m.Y');
        $live = $page->site?->source === 'live';
        $orig = $live ? $page->original : 'https://web.archive.org/web/' . $page->timestamp . '/' . $page->original;
        $style = 'all:initial;display:block;position:relative;z-index:2147483647;background:#111827;border-bottom:2px solid #d97706;color:#e5e7eb;font:13px/1.4 Arial,Helvetica,sans-serif;padding:6px 12px;text-align:left';
        $link = 'all:initial;color:#fbbf24;font:inherit;text-decoration:underline;cursor:pointer;margin-left:12px';

        return '<div id="wolffiles-wayback-bar" style="' . $style . '">'
            . '<a href="' . $e(WaybackUrl::home()) . '" style="' . $link . ';margin-left:0;font-weight:bold;text-decoration:none">Wolffiles Wayback</a>'
            . '<span style="all:initial;color:#e5e7eb;font:inherit;margin-left:12px">' . $a(__('wayback.banner', ['host' => $page->host, 'date' => $date])) . '</span>'
            . '<a href="' . $e(WaybackUrl::to($page->site->domain)) . '" style="' . $link . '">' . $a(__('wayback.start')) . '</a>'
            . '<a href="' . $e($orig) . '" target="_blank" rel="noopener" style="' . $link . '">' . ($live ? $a(__('wayback.original')) : 'archive.org') . '</a>'
            . '<a href="https://wolffiles.eu/contact" target="_blank" rel="noopener" style="' . $link . '">' . $a(__('wayback.removal')) . '</a>'
            // In Frames nur einmal anzeigen: nicht in winzigen/versteckten Frames und nicht unter einem vorhandenen Balken
            // Bilder, die archive.org nie gespeichert hat: unsichtbar statt Symbol für kaputtes Bild
            // Fehlt ein Menübild mit klickbaren Bereichen (usemap), zeigen wir dessen Links als Text an
            . '<script>document.addEventListener("error",function(e){var t=e.target;if(!t||t.tagName!=="IMG")return;'
            . 'var u=(t.getAttribute("usemap")||"").replace("#",""),m=u&&document.querySelector("map[name=\\""+u+"\\"],map[id=\\""+u+"\\"]");'
            . 'if(m&&!t.__wf){t.__wf=1;var d=document.createElement("div"),w=t.getAttribute("width"),h=t.getAttribute("height");'
            . 'd.style.cssText="display:inline-block;vertical-align:top;text-align:left;padding:6px 8px;box-sizing:border-box;font:bold 14px/1.9 Arial,sans-serif;"+(w?"width:"+w+"px;":"")+(h?"min-height:"+h+"px;":"");'
            . '[].forEach.call(m.querySelectorAll("area[href]"),function(a){var l=a.getAttribute("alt")||a.getAttribute("title")||"",x=a.getAttribute("href");'
            . 'if(!l){var y=x.replace(/[?#].*$/,"").replace(/[\\x27");\\s]+$/,"").replace(/\\/+$/,""),f=y.match(/([A-Za-z0-9_-]+)\\/(?:index|default|main|home)(\\.[A-Za-z0-9]{2,5})?$/i)||y.match(/([A-Za-z0-9_-]+)(\\.[A-Za-z0-9]{2,5})?$/);l=f?f[1].replace(/[_-]+/g," "):x;}'
            . 'var k=document.createElement("a");k.href=x;if(a.target)k.target=a.target;k.textContent=l.charAt(0).toUpperCase()+l.slice(1);'
            . 'k.style.cssText="display:block;color:#7a3b00;text-decoration:underline;";d.appendChild(k);});'
            . 't.parentNode.insertBefore(d,t);t.style.display="none";return;}'
            . 't.style.visibility="hidden";},true);</script>'
            . '<script>(function(s){try{if(window.top===window.self)return;var b=s.parentNode,p=window.parent.document;'
            . 'if(window.innerHeight<150||p.getElementById("wolffiles-wayback-bar"))b.parentNode.removeChild(b);}catch(e){}})(document.currentScript);</script>'
            . '</div>';
    }
}
