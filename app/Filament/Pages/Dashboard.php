<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\ActivityChart;
use App\Filament\Widgets\AttentionWidget;
use App\Filament\Widgets\DonationStatsWidget;
use App\Filament\Widgets\FastDlStatsWidget;
use App\Filament\Widgets\LatestUploadsWidget;
use App\Filament\Widgets\PendingUploadsWidget;
use App\Filament\Widgets\RecentActivityWidget;
use App\Filament\Widgets\StatsOverview;
use App\Filament\Widgets\SystemHealthWidget;
use App\Filament\Widgets\TrackerStatsWidget;
use App\Filament\Widgets\WelcomeWidget;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Contracts\Support\Htmlable;

class Dashboard extends BaseDashboard
{
    public function getTitle(): string | Htmlable
    {
        return __('Dashboard');
    }

    public static function getNavigationLabel(): string
    {
        return __('Dashboard');
    }

    public function getColumns(): int | array
    {
        return ['default' => 1, 'lg' => 2, 'xl' => 3];
    }

    public function getWidgets(): array
    {
        return [
            WelcomeWidget::class,
            AttentionWidget::class,
            StatsOverview::class,
            ActivityChart::class,
            SystemHealthWidget::class,
            PendingUploadsWidget::class,
            TrackerStatsWidget::class,
            DonationStatsWidget::class,
            FastDlStatsWidget::class,
            LatestUploadsWidget::class,
            RecentActivityWidget::class,
        ];
    }
}
