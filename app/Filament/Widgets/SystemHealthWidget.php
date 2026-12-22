<?php

namespace App\Filament\Widgets;

use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

/** System-Zustand: Version, Queues, fehlgeschlagene Jobs, Speicher, Laufzeit. */
class SystemHealthWidget extends Widget
{
    protected string $view = 'filament.widgets.system-health';

    protected static ?int $sort = 5;

    protected int | string | array $columnSpan = ['default' => 'full', 'xl' => 1];

    protected ?string $pollingInterval = '60s';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user && method_exists($user, 'hasRole') && $user->hasRole(config('filament-shield.super_admin.name'));
    }

    protected function getViewData(): array
    {
        return Cache::remember('admin-system-health:v1:' . app()->getLocale(), 60, function () {
            $queues = [];
            foreach (['default', 'tracker', 'tracker-high', 'tracker-low'] as $q) {
                try {
                    $queues[$q] = (int) Redis::connection(config('queue.connections.redis.connection', 'default'))
                        ->llen('queues:' . $q);
                } catch (\Throwable) {
                    $queues[$q] = null;
                }
            }

            $failed24 = $failedAll = null;
            try {
                $failed24 = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();
                $failedAll = DB::table('failed_jobs')->count();
            } catch (\Throwable) {
            }

            $free = @disk_free_space(base_path());
            $total = @disk_total_space(base_path());

            $load = function_exists('sys_getloadavg') ? (sys_getloadavg() ?: null) : null;

            return [
                'rows' => [
                    ['label' => __('Version'), 'value' => 'v' . config('app.version'), 'state' => 'ok'],
                    ['label' => 'Laravel / PHP', 'value' => app()->version() . ' / ' . PHP_VERSION, 'state' => 'ok'],
                    ['label' => __('Environment'), 'value' => app()->environment(), 'state' => app()->isProduction() ? 'ok' : 'warn'],
                    ['label' => __('Server load'), 'value' => $load ? implode(' · ', array_map(fn ($v) => number_format($v, 2), $load)) : '—', 'state' => $load && $load[0] > 16 ? 'warn' : 'ok'],
                    ['label' => __('Disk free'), 'value' => $free && $total ? self::size($free) . ' / ' . self::size($total) : '—', 'state' => $free && $total && $free / $total < 0.1 ? 'bad' : 'ok'],
                    ['label' => __('Failed jobs (24h)'), 'value' => $failed24 === null ? '—' : number_format($failed24, 0, ',', '.') . ' (' . __('total') . ' ' . number_format((int) $failedAll, 0, ',', '.') . ')', 'state' => $failed24 > 50 ? 'bad' : ($failed24 > 0 ? 'warn' : 'ok')],
                ],
                'queues' => $queues,
                'checked' => now(),
            ];
        });
    }

    private static function size(float $bytes): string
    {
        foreach (['TB' => 1 << 40, 'GB' => 1 << 30, 'MB' => 1 << 20] as $unit => $div) {
            if ($bytes >= $div) {
                return number_format($bytes / $div, 1, ',', '.') . ' ' . $unit;
            }
        }

        return number_format($bytes / 1024, 0) . ' KB';
    }
}
