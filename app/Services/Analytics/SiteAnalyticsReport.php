<?php

namespace App\Services\Analytics;

use Illuminate\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Alle Kennzahlen der Admin-Seite "Analytics" für einen Zeitraum.
 *
 * Vorher: ~40 Abfragen über site_analytics (21 Mio. Zeilen) bei jedem Aufruf,
 * teils direkt im Template, die Länderkarte allein 30 s – zusammen ~77 s.
 * Jetzt: 9 Abfragen (zusammengefasst, wo dieselben Zeilen gelesen werden),
 * Ergebnis gecacht und per Scheduler vorberechnet (analytics:warm).
 */
class SiteAnalyticsReport
{
    public const PERIODS = ['1', '7', '30', '90', 'all'];
    public const CACHE_VERSION = 1;

    /**
     * Sekunden, die ein Bericht als frisch gilt. Etwas länger als der
     * Scheduler-Takt (10 min / 30 min / 2 h / 6 h), damit normalerweise der
     * Scheduler neu rechnet und nicht ein Seitenaufruf.
     */
    public const FRESH = ['1' => 900, '7' => 2700, '30' => 9000, '90' => 25200, 'all' => 25200];
    public const STALE = 172800;

    public static function normalize(string $period): string
    {
        return in_array($period, self::PERIODS, true) ? $period : '7';
    }

    public static function startDate(string $period): ?string
    {
        $period = self::normalize($period);

        return $period === 'all' ? null : now()->subDays((int) $period)->toDateString();
    }

    public static function cacheKey(string $period): string
    {
        return 'analytics:report:' . self::normalize($period) . ':v' . self::CACHE_VERSION;
    }

    public static function get(string $period): array
    {
        $period = self::normalize($period);

        return Cache::flexible(self::cacheKey($period), [self::FRESH[$period], self::STALE], fn () => self::build($period));
    }

    public static function refresh(string $period): array
    {
        $period = self::normalize($period);
        $report = self::build($period);
        Cache::putMany([
            self::cacheKey($period) => $report,
            Repository::FLEXIBLE_CREATED_KEY_PREFIX . self::cacheKey($period) => now()->getTimestamp(),
        ], self::STALE);

        return $report;
    }

    public static function build(string $period): array
    {
        $start = self::startDate($period);
        $base = fn () => DB::table('site_analytics')->when($start, fn ($q) => $q->where('created_at', '>=', $start));

        // 1) Tageswerte + Traffic-Quellen in einem Durchlauf
        $days = $base()
            ->selectRaw("DATE(created_at) as date, COUNT(*) as views, SUM(is_unique_today) as visitors,
                SUM(referrer IS NULL AND utm_source IS NULL) as direct,
                SUM(referrer LIKE '%wolffiles.eu%') as internal,
                SUM(utm_source IS NOT NULL) as utm,
                SUM(referrer IS NULL) as no_referrer,
                SUM(referrer LIKE '%wolffiles%') as internal_loose")
            ->groupByRaw('DATE(created_at)')
            ->orderBy('date')
            ->get();

        $sum = fn (string $f) => (int) $days->sum(fn ($d) => (int) $d->{$f});
        $total = $sum('views');

        // 2) Heute
        $today = DB::table('site_analytics')
            ->where('created_at', '>=', today()->toDateString())
            ->selectRaw('COUNT(*) as views, COALESCE(SUM(is_unique_today), 0) as visitors')
            ->first();

        // 3) Länder: Liste (Top 20 nach Aufrufen) und Weltkarte aus einer Abfrage
        // Zweistufig über den Index (country, ip, created_at): COUNT(DISTINCT ip) sortiert je Land alle IPs neu (41 s)
        $countryRows = DB::query()
            ->fromSub($base()->selectRaw('country, ip, COUNT(*) as n')->whereNotNull('country')->groupBy('country', 'ip'), 't')
            ->selectRaw('country, SUM(n) as views, COUNT(*) as visitors')
            ->groupBy('country')
            ->get();

        // 4) Browser, Geräte, Sprachen in einem Durchlauf
        $bdl = $base()
            ->selectRaw('browser, device, locale, COUNT(*) as c')
            ->groupBy('browser', 'device', 'locale')
            ->get();
        $tally = function (string $field, string $as, ?int $limit = null) use ($bdl): array {
            $rows = $bdl->whereNotNull($field)
                ->groupBy($field)
                ->map(fn ($g, $k) => (object) [$field => $k, $as => (int) $g->sum('c')])
                ->sortByDesc($as)
                ->values();

            return ($limit ? $rows->take($limit) : $rows)->all();
        };

        // 5) Top-Seiten
        $topPages = $base()
            ->selectRaw('path, COUNT(*) as views, COUNT(DISTINCT ip) as unique_views')
            ->where('path', 'not like', '/admin%')
            ->groupBy('path')->orderByDesc('views')->limit(20)
            ->get()->all();

        // 6) Referrer: extern und intern aus einer Abfrage
        $refRows = $base()
            ->selectRaw('referrer, COUNT(*) as visits')
            ->whereNotNull('referrer')
            ->groupBy('referrer')
            ->get();
        // LIKE in MariaDB (utf8mb4_unicode_ci) ignoriert Groß/Klein -> stripos
        $has = fn (string $h, string $n) => stripos($h, $n) !== false;
        $external = $refRows->filter(fn ($r) => $r->referrer !== '' && ! $has($r->referrer, 'wolffiles.eu') && stripos($r->referrer, 'origin:') !== 0)
            ->sortByDesc('visits')->take(15)
            ->map(function ($r) {
                $r->domain = parse_url($r->referrer)['host'] ?? $r->referrer;

                return $r;
            })->values()->all();
        $internalNav = $refRows->filter(fn ($r) => $has($r->referrer, 'wolffiles.eu') && ! $has($r->referrer, '/admin'))
            ->sortByDesc('visits')->take(10)->values()->all();

        // 7) UTM
        $utmSources = $base()
            ->selectRaw('utm_source, COUNT(*) as visits, COUNT(DISTINCT ip) as visitors')
            ->whereNotNull('utm_source')
            ->groupBy('utm_source')->orderByDesc('visits')->limit(15)
            ->get()->all();
        $utmCampaigns = $base()
            ->selectRaw('utm_campaign, utm_source, COUNT(*) as visits, COUNT(DISTINCT ip) as visitors')
            ->whereNotNull('utm_campaign')
            ->groupBy('utm_campaign', 'utm_source')->orderByDesc('visits')->limit(15)
            ->get()->all();

        // 8) Heatmap (eigene, kleine Tabelle)
        $heat = fn () => DB::table('heatmap_clicks')->when($start, fn ($q) => $q->where('created_at', '>=', $start));

        $direct = $sum('direct');
        $internal = $sum('internal');
        $utm = $sum('utm');
        $externalCount = max(0, $total - $direct - $internal - $utm);
        $pct = fn (int $n) => $total > 0 ? round($n / $total * 100) : 0;

        return [
            'generated_at' => now()->toIso8601String(),
            'totals' => [
                'pageviews'          => $total,
                'unique_visitors'    => $sum('visitors'),
                'today_pageviews'    => (int) ($today->views ?? 0),
                'today_visitors'     => (int) ($today->visitors ?? 0),
                'all_time_visitors'  => DB::table('site_stats')->where('key', 'total_visitors')->value('value') ?? 0,
                'all_time_pageviews' => DB::table('site_stats')->where('key', 'total_pageviews')->value('value') ?? 0,
            ],
            'chartData' => [
                'labels'   => $days->map(fn ($d) => date('d.m', strtotime($d->date)))->all(),
                'views'    => $days->map(fn ($d) => (int) $d->views)->all(),
                'visitors' => $days->map(fn ($d) => (int) $d->visitors)->all(),
            ],
            'topPages'    => $topPages,
            'referrers'   => $external,
            'internalNav' => $internalNav,
            'footer'      => ['total' => $total, 'direct' => $sum('no_referrer'), 'internal' => $sum('internal_loose')],
            'countries'   => $countryRows->sortByDesc('views')->take(20)
                ->map(fn ($c) => (object) ['country' => $c->country, 'views' => (int) $c->views, 'visitors' => (int) $c->visitors, 'flag' => self::flag($c->country)])
                ->values()->all(),
            'countryMap'  => $countryRows->mapWithKeys(fn ($c) => [$c->country => (int) $c->visitors])->all(),
            'browsers'    => $tally('browser', 'count', 10),
            'devices'     => $tally('device', 'count'),
            'languages'   => $tally('locale', 'count'),
            'utmSources'  => $utmSources,
            'utmCampaigns' => $utmCampaigns,
            'trafficSources' => $total === 0 ? [] : [
                ['label' => 'Direct', 'count' => $direct, 'pct' => $pct($direct), 'color' => '#3b82f6'],
                ['label' => 'Internal', 'count' => $internal, 'pct' => $pct($internal), 'color' => '#8b5cf6'],
                ['label' => 'UTM / Campaigns', 'count' => $utm, 'pct' => $pct($utm), 'color' => '#f59e0b'],
                ['label' => 'External', 'count' => $externalCount, 'pct' => $pct($externalCount), 'color' => '#10b981'],
            ],
            'heatmapPages' => $heat()->selectRaw('path, COUNT(*) as clicks')
                ->groupBy('path')->orderByDesc('clicks')->limit(20)->get()->all(),
            'topClickedElements' => $heat()->selectRaw('element, path, COUNT(*) as clicks')
                ->whereNotNull('element')->groupBy('element', 'path')->orderByDesc('clicks')->limit(20)->get()->all(),
        ];
    }

    public static function flag(?string $code): string
    {
        if (! $code || strlen($code) !== 2) {
            return '🏳️';
        }
        $code = strtoupper($code);

        return mb_chr(0x1F1E6 + ord($code[0]) - ord('A')) . mb_chr(0x1F1E6 + ord($code[1]) - ord('A'));
    }
}
