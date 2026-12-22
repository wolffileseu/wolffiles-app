<?php

namespace App\Filament\Pages;

use App\Services\Analytics\SiteAnalyticsReport;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Alle Zahlen kommen aus SiteAnalyticsReport (gecacht, per Scheduler
 * vorberechnet). Diese Seite stellt selbst keine Abfragen auf site_analytics.
 */
class SiteAnalytics extends Page
{
    use \App\Filament\Concerns\TranslatesPageLabels;

    use HasPageShield;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-chart-bar';
    protected static string | \UnitEnum | null $navigationGroup = 'Analytics';
    protected static ?string $navigationLabel = 'Analytics';
    protected static ?int $navigationSort = 11;
    protected string $view = 'filament.pages.site-analytics';

    public string $period = '7';

    protected $queryString = ['period'];

    private ?array $report = null;

    public function setPeriod(string $period): void
    {
        $this->period = SiteAnalyticsReport::normalize($period);
        $this->report = null;
    }

    public function report(): array
    {
        return $this->report ??= SiteAnalyticsReport::get($this->period);
    }

    public function getAllData(): array
    {
        $r = $this->report();

        return [
            'totals'    => $r['totals'] + ['online' => Cache::get('online_count', 0)],
            'chartData' => $r['chartData'],
            'topPages'  => $r['topPages'],
            'referrers' => $r['referrers'],
            'countries' => $r['countries'],
            'browsers'  => $r['browsers'],
            'devices'   => $r['devices'],
            'languages' => $r['languages'],
        ];
    }

    public function getStartDate(): ?string
    {
        return SiteAnalyticsReport::startDate($this->period);
    }

    public function getInternalNavigation(): array { return $this->report()['internalNav']; }
    public function getReferrerFooter(): array { return $this->report()['footer']; }
    public function getCountryMapData(): array { return $this->report()['countryMap']; }
    public function getHeatmapPages(): array { return $this->report()['heatmapPages']; }
    public function getTopClickedElements(): array { return $this->report()['topClickedElements']; }
    public function getUtmSources(): array { return $this->report()['utmSources']; }
    public function getUtmCampaigns(): array { return $this->report()['utmCampaigns']; }
    public function getTrafficSources(): array { return $this->report()['trafficSources']; }

    public function getGeneratedAt(): ?string { return $this->report()['generated_at'] ?? null; }

    /** Einzelne Seite: klein genug für eine Live-Abfrage. */
    public function getHeatmapData(string $path = '/'): array
    {
        $start = $this->getStartDate();

        return DB::table('heatmap_clicks')
            ->selectRaw('x_percent, y_px, COUNT(*) as intensity')
            ->when($start, fn ($q) => $q->where('created_at', '>=', $start))
            ->where('path', $path)
            ->groupByRaw('ROUND(x_percent, 0), ROUND(y_px / 20) * 20')
            ->orderByDesc('intensity')
            ->limit(500)
            ->get()
            ->map(fn ($r) => ['x' => (float) $r->x_percent, 'y' => (int) $r->y_px, 'v' => (int) $r->intensity])
            ->toArray();
    }
}
