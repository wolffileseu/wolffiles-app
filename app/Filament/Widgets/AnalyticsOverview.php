<?php

namespace App\Filament\Widgets;

use App\Services\StatisticsService;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class AnalyticsOverview extends BaseWidget
{
    protected static ?int $sort = 0;
    protected int | string | array $columnSpan = 'full';

    protected function getStats(): array
    {
        $stats = StatisticsService::getContentStats();
        $downloadHistory = StatisticsService::getGlobalDownloadHistory(7);

        return [
            Stat::make(__('Total Files'), number_format($stats['total_files']))
                ->description($stats['uploads_today'] . ' ' . __('today'))
                ->descriptionIcon('heroicon-m-arrow-trending-up')
                ->color('success'),

            Stat::make(__('Pending Review'), $stats['pending_files'])
                ->description(__('Awaiting moderation'))
                ->descriptionIcon('heroicon-m-clock')
                ->color($stats['pending_files'] > 0 ? 'warning' : 'success'),

            Stat::make(__('Total Downloads'), number_format($stats['total_downloads']))
                ->description($stats['downloads_today'] . ' ' . __('today'))
                ->chart(array_values($downloadHistory))
                ->color('primary'),

            Stat::make(__('Avg. Rating'), $stats['avg_rating'] . ' ★')
                ->description(__('From rated files'))
                ->color('warning'),

            Stat::make(__('Uploads This Week'), $stats['uploads_this_week'])
                ->description($stats['uploads_this_month'] . ' ' . __('this month'))
                ->color('info'),

            Stat::make(__('Downloads This Week'), number_format($stats['downloads_this_week']))
                ->color('success'),
        ];
    }
}
