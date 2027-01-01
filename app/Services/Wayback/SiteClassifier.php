<?php

namespace App\Services\Wayback;

/**
 * Erkennt, ob eine archivierte Startseite noch die echte Community-Seite ist
 * oder schon Parkseite, Verkaufsangebot, Hoster-Standardseite oder Spam –
 * und rät die Kategorie einer Website.
 */
class SiteClassifier
{
    public const CATEGORIES = ['mod', 'clan', 'mapping', 'community', 'server', 'other'];

    /** Eindeutige Parkseiten und Hoster-Platzhalter */
    private const PARKED = '~(domain|website|site)\s+(name\s+)?(is|may\s+be|may\s+still\s+be)\s+(for\s+sale|available|expired|parked)'
        . '|parked\s+(free|domain|courtesy)|this\s+(web\s+)?page\s+is\s+parked|buy\s+this\s+domain|this\s+domain\s+(name\s+)?(has\s+expired|is\s+registered|may\s+be\s+for\s+sale|is\s+for\s+sale)'
        . '|godaddy|namecheap|sedoparking|hugedomains|afternic|bodis\.com|domain\s+available'
        . '|default\s+(parallels\s+)?plesk|plesk\s+panel\s+page|default\s+web\s+site\s+page|apache2?\s+(ubuntu\s+)?default\s+page|test\s+page\s+for\s+(the\s+)?apache'
        . '|account\s+(has\s+been\s+)?suspended|hosted\s+by\s+one\.com|webhosting\s+made\s+simple|registered\s+at\s+namecheap~i';

    /** Nur im Titel oder auf sehr kurzen Seiten ein Zeichen fürs Ende (in News kommt sowas auch vor) */
    private const WEAK = '~coming\s+soon|under\s+construction|hier\s+entsteht|site\s+en\s+construction|in\s+costruzione|for\s+sale|is\s+expired|^\s*index\s+of\s+/|^\s*strato\s*$'
        . '|php\s+version\s+not\s+supported|database\s+error|error\s+establishing|zurzeit\s+offline|temporarily\s+(offline|unavailable)|page\s+cannot\s+be\s+displayed|maintenance~i';

    /** Spiele-/Community-Bezug einer Seite (Domainname zählt nicht mit) */
    public const RELEVANT = '~wolfenstein|enemy\s*territory|\brtcw\b|\bw?:?et\b|\bclan|\bmaps?\b|mapping|\bmods?\b|modif|quake|\bq3|shader|radiant|gaming|\bgames?\b|server|ladder|league|frag|sniper|panzer|axis|allies~i';

    /** Archivierte Seite mit Bezug zu Wolfenstein/Spielen? */
    public static function relevant(string $html, string $domain = ''): bool
    {
        $html = self::utf8($html);
        $text = preg_replace('~<(script|style)[^>]*>.*?</\1>~is', ' ', $html);
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8') . ' ' . self::title($html);
        if ($domain !== '') {
            $text = str_ireplace([$domain, explode('.', $domain)[0]], ' ', $text);
        }

        return (bool) preg_match(self::RELEVANT, mb_substr($text, 0, 30000));
    }

    /** Eindeutig unser Thema – für Websites, die nur über einen Link gefunden wurden */
    public const WOLFENSTEIN = '~wolfenstein|enemy[\s-]*territory|\brtcw\b|\bet[:\s-]*(legacy|pro|pub|clan|maps?|server|scene|ladder|league|liga|mods?)\b|\bw:et\b|q3map|radiant|jaymod|nitmod|n!tmod|true\s*combat|punkbuster|quake\s*(3|iii)~i';

    public static function wolfenstein(string $html, string $domain = ''): bool
    {
        $html = self::utf8($html);
        // Auch Adressen und Alternativtexte zählen: viele Startseiten bestehen nur aus Bildern
        $text = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8') . ' ' . $domain;

        return (bool) preg_match(self::WOLFENSTEIN, mb_substr($text, 0, 200000));
    }

    /** Fehlerseite von archive.org selbst – kein Stand der Website */
    public static function isArchiveError(string $html): bool
    {
        return (bool) preg_match('~<title>\s*Internet Archive:\s*(Temporarily Offline|Error)|Wayback Machine has not archived~i', $html);
    }

    /** Typischer Spam übernommener Domains */
    private const SPAM = '~\b(casino|slot\s?88|slot\s+online|judi|togel|poker\s+online|viagra|cialis|porn|xxx|sex\s+(positions|video)|escort'
        . '|payday|cash\s+advance|debt\s+consolidation|replica\s+watches|essay\s+writing|crypto\s+(casino|betting)|sportsbook|betting\s+tips)\b~i';

    /** good = echte Seite, bad = geparkt/Spam, neutral = nicht entscheidbar (leer, nur Weiterleitung …) */
    public static function classify(string $html): string
    {
        $html = self::utf8($html);
        $title = preg_match('~<title[^>]*>(.*?)</title>~is', $html, $m) ? html_entity_decode(trim(strip_tags($m[1])), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
        $text = preg_replace('~<(script|style|noscript)[^>]*>.*?</\1>~is', ' ', $html);
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        $sample = $title . ' ' . mb_substr($text, 0, 4000);

        if (preg_match(self::PARKED, $title) || preg_match(self::PARKED, mb_substr($text, 0, 1500))) {
            return 'bad';
        }
        if (preg_match(self::WEAK, $title) || (mb_strlen($text) < 800 && preg_match(self::WEAK, $text))) {
            return 'bad';
        }
        if (preg_match(self::SPAM, $sample)) {
            return 'bad';
        }
        // Chinesisch/Japanisch/Koreanisch auf einer ehemals westlichen Community-Domain: fast immer Spam
        $letters = preg_match_all('/\p{L}/u', $sample);
        $cjk = preg_match_all('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', $sample);
        if ($letters > 20 && $cjk / $letters > 0.2) {
            return 'bad';
        }
        if (preg_match('~<frameset|<frame\s~i', $html)) {
            return $title !== '' ? 'good' : 'neutral';
        }
        if (mb_strlen($text) < 120) {
            return 'neutral';
        }

        return 'good';
    }

    public static function title(string $html): ?string
    {
        $html = self::utf8($html);
        if (! preg_match('~<title[^>]*>(.*?)</title>~is', $html, $m)) {
            return null;
        }
        $t = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return $t === '' ? null : mb_substr($t, 0, 120);
    }

    public static function guessCategory(string $domain, ?string $title = null): string
    {
        $s = mb_strtolower($domain . ' ' . $title);

        return match (true) {
            (bool) preg_match('/\bclan\b|clan[-.]|-clan|\[[a-z0-9]{1,6}\]|\bteam\b|squad|brigade|regiment|battalion|funteam/', $s) => 'clan',
            (bool) preg_match('/map(s|ping|per)?\b|level[- ]?design|shader|q3map|tutorial|editing|radiant|texture|model(s|ing)|design\b|prefab/', $s) => 'mapping',
            (bool) preg_match('/\bmod\b|mod\.|-mod|mod$|modification|truecombat|etpro|jaymod|noquarter|shrub|etpub|nitmod|silent|bot\b|omni-bot/', $s) => 'mod',
            (bool) preg_match('/server|stat(s|istics?|istiken)\b|tracker|master|splatterladder|hosting|ladder|league/', $s) => 'server',
            (bool) preg_match('/planet|files|forum|community|portal|news|gaming|wolf|territory|rtcw|wolfenstein/', $s) => 'community',
            default => 'other',
        };
    }

    private static function utf8(string $s): string
    {
        return mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
    }
}
