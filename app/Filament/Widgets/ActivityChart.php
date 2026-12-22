<?php

namespace App\Filament\Widgets;

use App\Services\StatisticsService;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Downloads, Uploads und Registrierungen der letzten 30 Tage. */
class ActivityChart extends ChartWidget
{
    protected static ?int $sort = 4;

    protected int | string | array $columnSpan = ['default' => 'full', 'xl' => 2];

    protected ?string $maxHeight = '300px';

    public ?string $filter = '30';

    public function getHeading(): ?string
    {
        return __('Activity');
    }

    public function getDescription(): ?string
    {
        return __('Downloads, uploads and sign-ups per day');
    }

    protected function getFilters(): ?array
    {
        return [
            '14' => __('14 days'),
            '30' => __('30 days'),
            '90' => __('90 days'),
        ];
    }

    private static function daily(string $table, int $days): array
    {
        $rows = DB::table($table)
            ->selectRaw('DATE(created_at) as d, COUNT(*) as n')
            ->where('created_at', '>=', now()->subDays($days - 1)->startOfDay())
            ->groupBy('d')
            ->pluck('n', 'd')
            ->all();
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = now()->subDays($i)->toDateString();
            $out[$d] = (int) ($rows[$d] ?? 0);
        }

        return $out;
    }

    protected function getData(): array
    {
        $days = in_array($this->filter, ['14', '30', '90'], true) ? (int) $this->filter : 30;

        $d = Cache::remember("admin-activity-chart:v1:$days", 300, fn () => [
            'downloads' => StatisticsService::getGlobalDownloadHistory($days),
            'uploads' => self::daily('files', $days),
            'signups' => self::daily('users', $days),
        ]);

        return [
            'datasets' => [
                [
                    'label' => __('Downloads'),
                    'data' => array_values($d['downloads']),
                    'borderColor' => '#f59e0b',
                    'backgroundColor' => 'rgba(245, 158, 11, 0.12)',
                    'fill' => true,
                    'tension' => 0.35,
                    'pointRadius' => 0,
                    'yAxisID' => 'y',
                ],
                [
                    'label' => __('Uploads'),
                    'data' => array_values($d['uploads']),
                    'borderColor' => '#38bdf8',
                    'backgroundColor' => 'rgba(56, 189, 248, 0.5)',
                    'type' => 'bar',
                    'borderRadius' => 4,
                    'yAxisID' => 'y1',
                ],
                [
                    'label' => __('Sign-ups'),
                    'data' => array_values($d['signups']),
                    'borderColor' => '#a78bfa',
                    'backgroundColor' => 'rgba(167, 139, 250, 0.5)',
                    'type' => 'bar',
                    'borderRadius' => 4,
                    'yAxisID' => 'y1',
                ],
            ],
            'labels' => array_map(fn ($x) => date('d.m.', strtotime($x)), array_keys($d['downloads'])),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'interaction' => ['mode' => 'index', 'intersect' => false],
            'plugins' => ['legend' => ['position' => 'bottom']],
            'scales' => [
                'y' => ['position' => 'left', 'beginAtZero' => true, 'grid' => ['color' => 'rgba(255,255,255,0.05)']],
                'y1' => ['position' => 'right', 'beginAtZero' => true, 'grid' => ['display' => false]],
                'x' => ['grid' => ['display' => false]],
            ],
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
