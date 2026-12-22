<?php

namespace App\Filament\Widgets;

use App\Services\StatisticsService;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Kennzahlen mit 14-Tage-Verlauf und Trend gegenüber der Vorwoche. */
class StatsOverview extends BaseWidget
{
    protected static ?int $sort = -8;

    protected int | string | array $columnSpan = 'full';

    protected ?string $pollingInterval = '120s';

    protected function getHeading(): ?string
    {
        return __('Key figures');
    }

    protected function getDescription(): ?string
    {
        return __('Last 14 days, compared with the week before');
    }

    /** @return array<string,int> Datum => Anzahl, lückenlos */
    private static function daily(string $table, string $column, int $days = 14, ?callable $scope = null): array
    {
        $q = DB::table($table)
            ->selectRaw("DATE($column) as d, COUNT(*) as n")
            ->where($column, '>=', now()->subDays($days - 1)->startOfDay());
        if ($scope) {
            $scope($q);
        }
        $rows = $q->groupBy('d')->pluck('n', 'd')->all();

        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = now()->subDays($i)->toDateString();
            $out[$d] = (int) ($rows[$d] ?? 0);
        }

        return $out;
    }

    /** Trendtext: letzte 7 Tage gegenüber den 7 Tagen davor. */
    private static function trend(array $series): array
    {
        $v = array_values($series);
        $now = array_sum(array_slice($v, -7));
        $before = array_sum(array_slice($v, -14, 7));
        if ($before === 0) {
            return [$now > 0 ? '+' . $now . ' ' . __('this week') : __('no change'), 'heroicon-m-minus', 'gray'];
        }
        $pct = (int) round(($now - $before) / $before * 100);

        return [
            ($pct >= 0 ? '+' : '') . $pct . ' % ' . __('vs. last week'),
            $pct >= 0 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down',
            $pct >= 0 ? 'success' : 'danger',
        ];
    }

    protected function getStats(): array
    {
        $data = Cache::remember('admin-kpis:v1', 300, function () {
            return [
                'files' => DB::table('files')->where('status', 'approved')->count(),
                'uploads' => self::daily('files', 'created_at'),
                'downloads' => StatisticsService::getGlobalDownloadHistory(14),
                'downloads_total' => (int) DB::table('files')->sum('download_count'),
                'users' => DB::table('users')->count(),
                'signups' => self::daily('users', 'created_at'),
                'comments' => self::daily('comments', 'created_at'),
                'comments_total' => DB::table('comments')->count(),
            ];
        });

        $fmt = fn ($n) => number_format((int) $n, 0, ',', '.');

        [$uT, $uI, $uC] = self::trend($data['uploads']);
        [$dT, $dI, $dC] = self::trend($data['downloads']);
        [$sT, $sI, $sC] = self::trend($data['signups']);
        [$cT, $cI, $cC] = self::trend($data['comments']);

        return [
            Stat::make(__('Files online'), $fmt($data['files']))
                ->description(array_sum($data['uploads']) . ' ' . __('uploads') . ' · ' . $uT)
                ->descriptionIcon($uI)
                ->chart(array_values($data['uploads']))
                ->color($uC === 'gray' ? 'primary' : $uC),
            Stat::make(__('Downloads'), $fmt($data['downloads_total']))
                ->description($fmt(array_sum($data['downloads'])) . ' ' . __('in 14 days') . ' · ' . $dT)
                ->descriptionIcon($dI)
                ->chart(array_values($data['downloads']))
                ->color($dC === 'gray' ? 'primary' : $dC),
            Stat::make(__('Registered users'), $fmt($data['users']))
                ->description(array_sum($data['signups']) . ' ' . __('new') . ' · ' . $sT)
                ->descriptionIcon($sI)
                ->chart(array_values($data['signups']))
                ->color($sC === 'gray' ? 'info' : $sC),
            Stat::make(__('Comments'), $fmt($data['comments_total']))
                ->description(array_sum($data['comments']) . ' ' . __('new') . ' · ' . $cT)
                ->descriptionIcon($cI)
                ->chart(array_values($data['comments']))
                ->color($cC === 'gray' ? 'info' : $cC),
        ];
    }
}
