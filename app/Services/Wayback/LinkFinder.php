<?php

namespace App\Services\Wayback;

use App\Console\Commands\WaybackFindSites;

/** Findet in archivierten Seiten die Websites, auf die sie verweisen: Linklisten, Partner, Banner, Frames. */
class LinkFinder
{
    /** Name der Ziel-Website klingt nach unserer Szene */
    public const NAME = '~wolf|rtcw|territory|(^|[.\-])et([.\-]|$)|et-|etmap|etpro|clan|quake|(^|[.\-])q3|radiant|shader|mapp(ing|er)|level-?design|trueco|nitmod|jaymod|shrub|omni-?bot|fritz~i';

    /** Seite ist eine Link-, Partner- oder Bannerliste */
    public const LINK_PAGE = '~link|partner|friend|freunde|banner|sponsor|affiliat|liens|amis|lenker|clans?\b~i';

    /** @return array<string, string> Schlüssel der Website => Beispieladresse */
    public static function external(string $html, string $base, string $ownDomain): array
    {
        $out = [];
        preg_match_all('~<(?:a|area|frame|iframe|img|form|embed|meta)\b[^>]*?\b(?:href|src|action|content)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>"\']+))~i', $html, $m, PREG_SET_ORDER);
        foreach ($m as $hit) {
            $raw = html_entity_decode(trim(end($hit)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $raw = preg_replace('~^\d+\s*;\s*url\s*=\s*~i', '', $raw); // <meta refresh>
            $urls = [];
            if (preg_match('~^(https?:)?//~i', $raw)) {
                $urls[] = WaybackArchive::resolve($base, $raw);
            }
            // Zähler- und Weiterleitungsskripte: out.php?url=http://…
            if (preg_match('~[?&=]((?:https?://|https?%3A%2F%2F)[^&]+)~i', $raw, $q)) {
                $urls[] = rawurldecode($q[1]);
            }
            foreach (array_filter($urls) as $url) {
                $key = WaybackFindSites::key($url);
                $host = $key ? explode('/', $key)[0] : null;
                if (! $key || mb_strlen($key) > 190 || $host === $ownDomain || str_ends_with($host, '.' . $ownDomain)) {
                    continue;
                }
                $out[$key] ??= mb_substr($url, 0, 500);
            }
        }

        return $out;
    }

    /** Starke Spur: Name passt, oder der Link steht auf einer Startseite bzw. Linkseite */
    public static function strong(string $key, string $path, ?string $title): bool
    {
        return preg_match(self::NAME, explode('/', $key)[0]) || in_array($path, ['/', '/index.html', '/index.htm', '/index.php'], true)
            || preg_match(self::LINK_PAGE, $path . ' ' . $title);
    }
}
