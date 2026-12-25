<?php

namespace App\Console\Commands;

use App\Models\WaybackCandidate;
use App\Models\WaybackSite;
use App\Services\Wayback\SiteClassifier;
use App\Services\Wayback\WaybackArchive;
use App\Services\Wayback\WaybackUrl;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Sucht in Readmes und Beschreibungen aller Dateien nach Webadressen (Clans, Mapper, Mods …)
 * und prüft, ob archive.org davon etwas gespeichert hat → Vorschläge fürs Wayback-Archiv.
 */
class WaybackFindSites extends Command
{
    protected $signature = 'wayback:find-sites
        {--scan : Dateien nach Adressen durchsuchen}
        {--check=0 : so viele neue Vorschläge bei archive.org prüfen}
        {--auto=0 : so viele geprüfte Vorschläge automatisch (mit erkannter Zeitgrenze) ins Archiv aufnehmen}
        {--budget=50 : Sekunden für die Prüfung}';

    protected $description = 'Websites aus Datei-Readmes als Vorschläge fürs Wayback-Archiv sammeln';

    /** Große/allgemeine Dienste – keine Community-Seiten, oder viel zu groß */
    public const IGNORE = [
        'github.com', 'github.io', 'discord.gg', 'discord.com', 'discordapp.com', 'youtube.com', 'youtu.be', 'google.com', 'google.de',
        'wikipedia.org', 'wikibooks.org', 'wikimedia.org', 'microsoft.com', 'adobe.com', 'apple.com', 'mozilla.org', 'facebook.com',
        'twitter.com', 'x.com', 'instagram.com', 'twitch.tv', 'paypal.com', 'amazon.com', 'ebay.com', 'yahoo.com', 'hotmail.com',
        'gmail.com', 'msn.com', 'aol.com', 'gmx.de', 'gmx.net', 'web.de', 'mail.ru', 'yandex.ru', 'archive.org', 'wolffiles.eu',
        'moddb.com', 'steampowered.com', 'steamcommunity.com', 'idsoftware.com', 'activision.com', 'bethesda.net',
        'textures.com', 'cgtextures.com', 'sourceforge.net', 'dropbox.com', 'mediafire.com', 'imgur.com', 'photobucket.com',
        'icq.com', 'teamspeak.com', 'winzip.com', 'rarlab.com', 'w3.org', 'php.net', 'python.org', 'gnu.org', 'opensource.org',
        'creativecommons.org', 'bit.ly', 'tinyurl.com', 'reddit.com', 'linkedin.com', 'blogspot.com', 'wordpress.com', 'nvidia.com', 'ati.com', 'amd.com',
    ];

    /** Riesige Portale/Netzwerke: nicht automatisch, nur von Hand (sonst Millionen Adressen) */
    public const AUTO_SKIP = [
        'splashdamage.com', 'planetquake.com', 'gamespy.com', 'filefront.com', 'fileplanet.com', 'gamefront.com', 'ign.com',
        'gamespot.com', 'pcgamer.com', 'etlegacy.com', 'quakeworld.nu', 'warchest.com', 'freeforums.org', 'forumotion.com',
        'fearless-assassins.com', 'mygamingtalk.com', 'theburrow.com', 'moddb.com', 'gamebanana.com', 'steamcommunity.com',
    ];

    /** Gratis-Webspace: die eigentliche Seite steckt im ersten Verzeichnis (geocities.com/xyz/) */
    public const FREEHOSTS = [
        'geocities.com', 'members.lycos.co.uk', 'members.lycos.de', 'members.lycos.fr', 'home.arcor.de', 'freewebs.com', 'angelfire.com',
        'home.comcast.net', 'hot.ee', 'members.aol.com', 'tripod.com', 'home.t-online.de', 'mitglied.lycos.de', 'people.freenet.de',
        'home.wanadoo.nl', 'home.planet.nl', 'webs.com', 'members.chello.nl', 'home.online.no', 'members.tripod.com',
    ];

    public function handle(): int
    {
        if ($this->option('scan')) {
            $this->scan();
        }
        $until = microtime(true) + (int) $this->option('budget');
        if ((int) $this->option('check') > 0) {
            $this->check((int) $this->option('check'), $until);
        }
        if ((int) $this->option('auto') > 0) {
            $this->auto((int) $this->option('auto'), $until);
        }

        return self::SUCCESS;
    }

    /** Schlüssel einer Adresse: Domain, bei Gratis-Webspace Domain + erstes Verzeichnis. Null = uninteressant. */
    public static function key(string $url): ?string
    {
        $url = preg_replace('#^(https?://)?#i', 'http://', trim($url, " \t\n\r\0\x0B.,;:)]}>'\""));
        $p = parse_url($url);
        $host = strtolower((string) ($p['host'] ?? ''));
        if ($host === '' || ! str_contains($host, '.') || filter_var($host, FILTER_VALIDATE_IP)) {
            return null;
        }
        $host = WaybackUrl::cleanDomain($host);
        if (! preg_match('/\.[a-z]{2,}$/', $host)) {
            return null;
        }
        foreach (self::IGNORE as $ig) {
            if ($host === $ig || str_ends_with($host, '.' . $ig)) {
                return null;
            }
        }
        foreach (self::FREEHOSTS as $fh) {
            if ($host === $fh || str_ends_with($host, '.' . $fh)) {
                if ($host !== $fh) {
                    return $host; // xyz.tripod.com – eigene Subdomain
                }
                $seg = array_values(array_filter(explode('/', (string) ($p['path'] ?? ''))));
                $dir = $seg[0] ?? '';
                // GeoCities: Stadtteil + Hausnummer (geocities.com/TimesSquare/1234)
                if ($host === 'geocities.com' && isset($seg[1]) && ctype_digit($seg[1])) {
                    $dir .= '/' . $seg[1];
                }

                return $dir !== '' && preg_match('#^[~\w.\-/]+$#', $dir) && ! str_contains($seg[0], '.') ? $host . '/' . $dir : null;
            }
        }

        return $host;
    }

    private function scan(): void
    {
        $found = []; // key => [mentions, file_ids, sample]
        DB::table('files')->select(['id', 'readme_content', 'description'])->orderBy('id')
            ->chunk(1000, function ($rows) use (&$found) {
                foreach ($rows as $r) {
                    $text = ($r->readme_content ?? '') . "\n" . ($r->description ?? '');
                    if (! preg_match_all('~(?:https?://|www\.)[a-z0-9][a-z0-9.\-]*\.[a-z]{2,}(?::\d+)?(?:/[^\s<>"\'()\[\]]*)?~i', $text, $m)) {
                        continue;
                    }
                    $seen = [];
                    foreach ($m[0] as $u) {
                        $k = self::key($u);
                        if (! $k || isset($seen[$k])) {
                            continue;
                        }
                        $seen[$k] = true;
                        $f = $found[$k] ?? [0, [], $u];
                        $f[0]++;
                        if (count($f[1]) < 50) {
                            $f[1][] = $r->id;
                        }
                        $found[$k] = $f;
                    }
                }
            });

        $sites = WaybackSite::pluck('include_subdomains', 'domain')->all();
        $n = 0;
        foreach ($found as $k => [$mentions, $ids, $sample]) {
            $host = explode('/', $k)[0];
            $site = null;
            foreach ($sites as $d => $sub) {
                if ($host === $d || ($sub && str_ends_with($host, '.' . $d))) {
                    $site = $d;
                    break;
                }
            }
            $c = WaybackCandidate::firstOrNew(['domain' => $k]);
            $c->fill(['mentions' => $mentions, 'file_ids' => $ids, 'sample_url' => mb_substr($sample, 0, 500)]);
            if ($site && in_array($c->status ?? 'new', ['new', 'checked', 'missing'], true)) {
                $c->status = 'added';
                $c->site_id = WaybackSite::where('domain', $site)->value('id');
            }
            $c->status ??= 'new';
            $c->save();
            $n++;
        }
        $this->info("{$n} Websites aus " . DB::table('files')->count() . ' Dateien gesammelt');
    }

    private function check(int $limit, float $until): void
    {
        $todo = WaybackCandidate::where('status', 'new')->orderByDesc('mentions')->limit($limit)->get();
        foreach ($todo as $c) {
            if (microtime(true) > $until || Cache::get('wayback:throttled-until', 0) > time()) {
                break;
            }
            WaybackArchive::pace();
            try {
                $res = Http::withUserAgent(WaybackArchive::UA)->timeout(60)->get('https://web.archive.org/cdx/search/cdx', [
                    'url' => $c->domain . '/', 'fl' => 'timestamp', 'filter' => 'statuscode:200',
                    'collapse' => 'timestamp:4', 'output' => 'json',
                ]);
            } catch (\Throwable) {
                break; // archive.org nicht erreichbar → nächster Lauf
            }
            if (in_array($res->status(), [403, 451], true)) {
                // Vom Inhaber bei archive.org gesperrt → nichts zu holen, nicht ewig wiederholen
                $c->fill(['status' => 'missing', 'note' => 'bei archive.org gesperrt (HTTP ' . $res->status() . ')', 'checked_at' => now()])->save();
                $this->line("{$c->domain}: bei archive.org gesperrt");

                continue;
            }
            $body = trim($res->body());
            $rows = $body === '' ? [] : json_decode($body, true);
            if (! $res->successful() || ! is_array($rows)) {
                if ($res->status() === 429 || $res->serverError()) {
                    $this->warn('archive.org überlastet (HTTP ' . $res->status() . ') – nächster Lauf');

                    break;
                }
                // Unerwartete Antwort nur für diesen Vorschlag: vermerken, weiter mit dem nächsten
                $c->fill(['status' => 'missing', 'note' => 'CDX-Antwort unbrauchbar (HTTP ' . $res->status() . ')', 'checked_at' => now()])->save();
                $this->warn("{$c->domain}: HTTP {$res->status()}");

                continue;
            }
            $ts = array_values(array_filter(array_map(fn ($r) => $r[0] ?? null, array_slice($rows, 1))));
            $c->fill([
                'status' => $ts ? 'checked' : 'missing',
                'first_capture' => $ts[0] ?? null, 'last_capture' => $ts ? end($ts) : null,
                'years' => count($ts), 'checked_at' => now(),
            ])->save();
            $this->line("{$c->domain}: " . ($ts ? substr($ts[0], 0, 4) . '–' . substr(end($ts), 0, 4) : 'nicht bei archive.org'));
        }
    }

    /**
     * Geprüfte Vorschläge selbst aufnehmen: Startseite Jahr für Jahr von hinten prüfen,
     * bis die echte Seite kommt; was danach kam (Parkseite, Verkauf, Spam, leer) bleibt draußen.
     */
    private function auto(int $limit, float $until): void
    {
        $todo = WaybackCandidate::where('status', 'checked')->whereNull('note')->where('domain', 'not like', '%/%')
            ->orderByDesc('mentions')->limit($limit)->get();
        foreach ($todo as $c) {
            if (microtime(true) > $until || Cache::get('wayback:throttled-until', 0) > time()) {
                break;
            }
            foreach (self::AUTO_SKIP as $big) {
                if ($c->domain === $big || str_ends_with($c->domain, '.' . $big)) {
                    $c->update(['note' => 'sehr groß/allgemein – bitte von Hand entscheiden']);

                    continue 2;
                }
            }
            if ($site = WaybackSite::where('domain', $c->domain)->first()) {
                $c->update(['status' => 'added', 'site_id' => $site->id]);

                continue;
            }

            $years = $this->yearlyRoots($c->domain);
            if ($years === null) {
                break; // archive.org gerade nicht erreichbar
            }
            if (! $years) {
                $c->update(['status' => 'missing', 'note' => 'keine Startseite bei archive.org']);

                continue;
            }

            $good = null;
            $endAfter = null; // frühester schlechter/leerer Stand nach dem letzten guten
            $html = '';
            $foreign = false;
            $tries = 0;
            foreach (array_reverse($years) as $ts) {
                if (microtime(true) > $until) {
                    continue 2; // Zeit um → dieser Vorschlag im nächsten Lauf von vorn
                }
                if (++$tries > 12) {
                    break;
                }
                $body = $this->root($c->domain, $ts);
                if ($body === null) {
                    return; // gedrosselt
                }
                $verdict = SiteClassifier::classify($body);
                if ($verdict === 'good' && SiteClassifier::relevant($body, $c->domain)) {
                    $good = $ts;
                    $html = $body;
                    break;
                }
                // echte Seite, aber ohne Spiele-Bezug: übernommene Domain (oder gar keine Community-Seite)
                $foreign = $foreign || $verdict === 'good';
                $endAfter = $ts;
            }
            if (! $good) {
                $c->update($foreign
                    ? ['note' => 'automatisch: kein Wolfenstein-/Spiele-Bezug erkannt – bitte prüfen']
                    : ['status' => 'ignored', 'note' => 'automatisch: nur Parkseiten, Spam oder leere Seiten gefunden']);
                $this->line("{$c->domain}: " . ($foreign ? 'kein Bezug erkannt' : 'nichts Echtes'));

                continue;
            }
            $title = SiteClassifier::title($html);

            // Grenze: Ende des letzten guten Jahres, spätestens der Tag vor dem ersten schlechten Stand
            $cap = null;
            if ($endAfter) {
                $cap = min(substr($good, 0, 4) . '-12-31', \Carbon\Carbon::createFromFormat('YmdHis', $endAfter)->subDay()->toDateString());
            }
            $category = SiteClassifier::guessCategory($c->domain, $title);
            $site = WaybackSite::create([
                'domain' => $c->domain, 'title' => $title ?: $c->domain, 'category' => $category, 'source' => 'archive.org',
                'status' => 'queued', 'snapshot_to' => $cap ? $cap . ' 23:59:59' : null, 'is_public' => true,
                'include_subdomains' => true, 'import_files' => false,
            ]);
            $c->update(['status' => 'added', 'site_id' => $site->id, 'category' => $category,
                'note' => 'automatisch aufgenommen' . ($cap ? ', bis ' . $cap : ', ohne Grenze')]);
            Cache::forget('wayback:sites');
            $this->info("{$c->domain}: aufgenommen ({$category}" . ($cap ? ", bis {$cap}" : '') . ')');
        }
    }

    /** Ein Stand der Startseite je Jahr (aufsteigend); [] = nichts/gesperrt, null = archive.org nicht erreichbar */
    private function yearlyRoots(string $domain): ?array
    {
        WaybackArchive::pace();
        try {
            $res = Http::withUserAgent(WaybackArchive::UA)->timeout(60)->get('https://web.archive.org/cdx/search/cdx', [
                'url' => $domain . '/', 'fl' => 'timestamp', 'filter' => 'statuscode:200', 'collapse' => 'timestamp:4', 'output' => 'json',
            ]);
        } catch (\Throwable) {
            return null;
        }
        if (in_array($res->status(), [403, 451], true)) {
            return [];
        }
        $rows = json_decode(trim($res->body()) ?: '[]', true);
        if (! $res->successful() || ! is_array($rows)) {
            return null;
        }

        return array_values(array_filter(array_map(fn ($r) => $r[0] ?? null, array_slice($rows, 1))));
    }

    /** Startseite in einem Stand; '' = fehlt, null = gedrosselt/offline */
    private function root(string $domain, string $ts): ?string
    {
        WaybackArchive::pace();
        try {
            $res = Http::withUserAgent(WaybackArchive::UA)->timeout(60)->withOptions(['allow_redirects' => ['max' => 5]])
                ->get('https://web.archive.org/web/' . $ts . 'id_/http://' . $domain . '/');
        } catch (\Throwable) {
            return null;
        }
        if ($res->status() === 429 || $res->serverError()) {
            return null;
        }

        if (! $res->successful()) {
            return '';
        }
        $body = mb_strcut($res->body(), 0, 2_000_000);

        return SiteClassifier::isArchiveError($body) ? null : $body;
    }
}
