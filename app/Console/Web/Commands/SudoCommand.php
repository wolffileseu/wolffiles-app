<?php

declare(strict_types=1);

namespace App\Console\Web\Commands;

use App\Console\Web\BaseCommand;
use App\Console\Web\ConsoleContext;
use App\Console\Web\Screen;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * Read-only operations plus one safe write (cache rebuild).
 *
 * Anything that touches game servers deliberately stays out of here: that runs
 * through Pterodactyl with its own audit trail.
 */
final class SudoCommand extends BaseCommand
{
    /** Panel columns, adding up to 66. */
    private const W_LABEL = 24;

    private const W_NUM = 12;

    public static function name(): string
    {
        return 'sudo';
    }

    public static function group(): string
    {
        return 'Admin';
    }

    public static function help(): string
    {
        return 'Admin tools (sudo help)';
    }

    public static function usage(): ?string
    {
        return 'sudo <queue|cache|disk|user> [argument]';
    }

    public static function role(): ?string
    {
        return 'super_admin';
    }

    /** @return list<string> */
    public static function areas(): array
    {
        return ['queue', 'cache', 'disk', 'user'];
    }

    public function handle(array $args, ConsoleContext $context, Screen $out): void
    {
        match (mb_strtolower($this->arg($args) ?? 'help')) {
            'queue' => $this->queue($out),
            'cache' => $this->cache($out),
            'disk' => $this->disk($out),
            'user' => $this->user($this->rest($args, 1), $out),
            default => $this->usageList($out),
        };
    }

    private function usageList(Screen $out): void
    {
        $out->head('sudo — available areas')->blank();

        foreach ([
            'sudo queue' => 'Redis queue depth and worker count',
            'sudo cache' => 'Rebuild the caches in the correct order',
            'sudo disk' => 'Storage usage',
            'sudo user <name>' => 'Look up a user and their roles',
        ] as $command => $help) {
            $out->raw('  '.Screen::c('W', Screen::pad($command, 20)).Screen::c('a', $help));
        }
    }

    private function queue(Screen $out): void
    {
        $rows = [Screen::c('sel', Screen::pad(
            '  '.Screen::pad('QUEUE', self::W_LABEL)
            .Screen::lpad('PENDING', self::W_NUM)
            .Screen::lpad('RESERVED', self::W_NUM), 66
        ))];

        foreach (config('console.queues', []) as $queue) {
            try {
                $pending = (int) Redis::llen('queues:'.$queue);
                $reserved = (int) Redis::zcard('queues:'.$queue.':reserved');
            } catch (Throwable $e) {
                report($e);
                $rows[] = Screen::c('R', Screen::pad('  '.$queue.' — Redis not reachable', 66));

                continue;
            }

            $rows[] = '  '.Screen::c('W', Screen::pad($queue, self::W_LABEL))
                .Screen::c($pending > 5000 ? 'R' : 'Y', Screen::lpad(number_format($pending), self::W_NUM))
                .Screen::c('a', Screen::lpad(number_format($reserved), self::W_NUM))
                .Screen::pad('', 66 - 2 - self::W_LABEL - (2 * self::W_NUM));
        }

        $rows[] = Screen::pad('', 66);

        $out->panel('REDIS · QUEUES', $rows);
    }

    private function cache(Screen $out): void
    {
        $steps = ['optimize:clear', 'config:cache', 'route:cache', 'view:cache', 'filament:cache-components'];

        $out->warn('Rebuilding caches in the correct order.');

        foreach ($steps as $step) {
            try {
                Artisan::call($step);
                $out->raw('  '.Screen::c('d', 'php artisan ').Screen::c('W', $step).' '.Screen::c('G', 'OK'));
            } catch (Throwable $e) {
                report($e);
                $out->raw('  '.Screen::c('d', 'php artisan ').Screen::c('W', $step).' '.Screen::c('R', 'FAILED'));

                return;
            }
        }

        $out->line('Done. No thundering herd.', 'G');
    }

    private function disk(Screen $out): void
    {
        $out->raw(Screen::c('Y', Screen::pad('PATH', 34).Screen::lpad('SIZE', 8)
            .Screen::lpad('USED', 8).Screen::lpad('FREE', 8).Screen::lpad('USE%', 7)));

        $unreadable = 0;

        foreach (config('console.disks', []) as $path) {
            $path = str_starts_with($path, '/') ? $path : base_path($path);

            $total = @disk_total_space($path);
            $free = @disk_free_space($path);

            if ($total === false || $free === false || $total <= 0) {
                $unreadable++;
                $out->raw(Screen::c('d', Screen::pad($this->shorten($path), 34).Screen::lpad('not readable', 31)));

                continue;
            }

            $used = $total - $free;
            $percent = (int) round($used / $total * 100);

            $out->raw(
                Screen::c('C', Screen::pad($this->shorten($path), 34))
                .Screen::pad('', 0)
                .Screen::c('a', Screen::lpad($this->human($total), 8)
                    .Screen::lpad($this->human($used), 8)
                    .Screen::lpad($this->human($free), 8))
                .Screen::c($percent >= 90 ? 'R' : 'Y', Screen::lpad($percent.'%', 7))
            );
        }

        if ($unreadable > 0) {
            $out->blank()->hint('Paths outside open_basedir cannot be measured by PHP-FPM.');
        }
    }

    private function user(string $name, Screen $out): void
    {
        if ($name === '') {
            $out->warn('Usage: sudo user <name or email>');

            return;
        }

        $model = config('console.user_model');

        $user = $model::query()
            ->where('name', $name)
            ->orWhere('email', $name)
            ->first();

        if ($user === null) {
            $out->error('No such user.');

            return;
        }

        $roles = method_exists($user, 'getRoleNames') ? $user->getRoleNames()->implode(', ') : '—';

        $out->head((string) $user->name)
            ->raw('  Roles        '.Screen::c('C', $roles !== '' ? $roles : 'none'))
            ->raw('  Registered   '.e(optional($user->created_at)->format('d M Y') ?? '—'))
            ->raw('  Last login   '.e(optional($user->last_login_at ?? null)?->diffForHumans() ?? '—'));
    }

    /** Keep the vhost prefix out of the way; it is the same for every row. */
    private function shorten(string $path): string
    {
        $base = base_path();

        if ($path === $base) {
            return 'application root';
        }

        if (str_starts_with($path, $base)) {
            return '…'.mb_substr($path, mb_strlen($base));
        }

        return mb_strlen($path) > 33 ? '…'.mb_substr($path, -32) : $path;
    }

    private function human(float $bytes): string
    {
        return $bytes >= 1099511627776
            ? number_format($bytes / 1099511627776, 1).'T'
            : number_format($bytes / 1073741824).'G';
    }
}
