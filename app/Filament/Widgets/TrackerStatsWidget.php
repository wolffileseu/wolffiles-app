<?php

namespace App\Filament\Widgets;

use App\Models\Tracker\TrackerServer;
use App\Models\Tracker\TrackerPlayer;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class TrackerStatsWidget extends BaseWidget
{
    protected static ?int $sort = 10;

    protected int | string | array $columnSpan = ['default' => 'full', 'xl' => 1];

    protected function getColumns(): int | array
    {
        return 1;
    }

    protected function getHeading(): ?string
    {
        return __('Tracker');
    }

    protected function getDescription(): ?string
    {
        return __('Game servers and players');
    }

    protected function getStats(): array
    {
        $onlineServers = TrackerServer::where('is_online', true)->count();
        $totalServers = TrackerServer::active()->count();
        $onlinePlayers = TrackerServer::where('is_online', true)->sum('current_players');

        return [
            Stat::make(__('Servers Online'), $onlineServers . ' / ' . $totalServers)
                ->description(__('Active servers being tracked'))
                ->icon('heroicon-o-server-stack')
                ->color('success'),
            Stat::make(__('Players Online'), number_format($onlinePlayers))
                ->description(__('Currently playing'))
                ->icon('heroicon-o-users')
                ->color('info'),
            Stat::make(__('Players Tracked'), number_format(TrackerPlayer::count()))
                ->description(TrackerPlayer::where('last_seen_at', '>=', now()->subDay())->count() . ' ' . __('active today'))
                ->icon('heroicon-o-user-group')
                ->color('primary'),
        ];
    }
}
