<?php

declare(strict_types=1);

namespace App\Console\Web;

use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Real facts about the machine this application runs on.
 *
 * Reads /proc and /etc/os-release when the web user is allowed to. Under Plesk
 * the open_basedir restriction usually hides /proc from PHP-FPM, so anything
 * that cannot be read falls back to the values in config('console.machine').
 * Live readings always win when they are available.
 */
final class ServerInfo
{
    public static function boot(): array
    {
        return Cache::remember('wolfdos:machine', 300, static function (): array {
            $fallback = config('console.machine', []);

            $cpu = self::cpu($fallback);
            $mem = self::memoryKb($fallback);
            $uptime = self::uptime();

            return [
                'host' => $fallback['host'] ?? php_uname('n'),
                'cpu' => $cpu['model'],
                'cpu_detail' => $cpu['detail'],
                'cores' => $cpu['cores'],
                'threads' => $cpu['threads'],
                'mhz' => $cpu['mhz'],
                'memKB' => $mem['total'],
                'memGB' => $mem['total'] > 0 ? round($mem['total'] / 1048576, 1) : 0,
                'memFreeGB' => $mem['available'] > 0 ? round($mem['available'] / 1048576, 1) : 0,
                'os' => self::os($fallback),
                'kernel' => php_uname('r'),
                'arch' => php_uname('m'),
                'php' => PHP_VERSION,
                'uptime' => $uptime,
                'load' => self::load(),
                'live' => self::read('/proc/cpuinfo') !== null,
                'open_basedir' => (string) ini_get('open_basedir'),
            ];
        });
    }

    /** @return array{model: string, detail: string, cores: int, threads: int, mhz: int} */
    private static function cpu(array $fallback): array
    {
        $model = '';
        $threads = 0;
        $cores = 0;
        $mhz = 0;
        $sockets = 1;

        $raw = self::read('/proc/cpuinfo');

        if ($raw !== null) {
            $physical = [];
            $coresPerSocket = 0;

            foreach (preg_split('/\R/', $raw) ?: [] as $line) {
                if (! str_contains($line, ':')) {
                    continue;
                }

                [$key, $value] = array_map('trim', explode(':', $line, 2));

                match ($key) {
                    'model name' => $model = $model === '' ? $value : $model,
                    'processor' => $threads++,
                    'cpu cores' => $coresPerSocket = max($coresPerSocket, (int) $value),
                    'physical id' => $physical[$value] = true,
                    'cpu MHz' => $mhz = $mhz === 0 ? (int) round((float) $value) : $mhz,
                    default => null,
                };
            }

            $sockets = max(1, count($physical));
            $cores = $coresPerSocket > 0 ? $coresPerSocket * $sockets : $threads;
        }

        // Anything /proc did not give us comes from the config.
        $model = $model !== '' ? $model : (string) ($fallback['cpu'] ?? 'unknown processor');
        $cores = $cores > 0 ? $cores : (int) ($fallback['cores'] ?? 0);
        $threads = $threads > 0 ? $threads : (int) ($fallback['threads'] ?? 0);
        $mhz = $mhz > 0 ? $mhz : (int) ($fallback['mhz'] ?? 0);

        $model = preg_replace('/\((R|TM)\)|®|™/', '', $model) ?? $model;
        $model = preg_replace('/\s+CPU\s+/', ' ', $model) ?? $model;
        $model = trim(preg_replace('/\s+/', ' ', $model) ?? $model);

        $parts = [];

        if ($cores > 0) {
            $parts[] = $cores.' core'.($cores === 1 ? '' : 's');
        }

        if ($threads > 0) {
            $parts[] = $threads.' thread'.($threads === 1 ? '' : 's');
        }

        if ($sockets > 1) {
            $parts[] = $sockets.' sockets';
        }

        if ($mhz > 0) {
            $parts[] = number_format($mhz).' MHz';
        }

        return [
            'model' => $model === '' ? 'unknown processor' : $model,
            'detail' => implode(' · ', $parts),
            'cores' => $cores,
            'threads' => $threads,
            'mhz' => $mhz,
        ];
    }

    /** @return array{total: int, available: int} in kilobytes */
    private static function memoryKb(array $fallback): array
    {
        $raw = self::read('/proc/meminfo');

        if ($raw === null) {
            $gb = (float) ($fallback['memory_gb'] ?? 0);

            return [
                'total' => $gb > 0 ? (int) round($gb * 1048576) : 0,
                'available' => 0,
            ];
        }

        $grab = static function (string $key) use ($raw): int {
            return preg_match('/^'.$key.':\s+(\d+) kB/m', $raw, $m) ? (int) $m[1] : 0;
        };

        return [
            'total' => $grab('MemTotal'),
            'available' => $grab('MemAvailable'),
        ];
    }

    private static function os(array $fallback): string
    {
        $raw = self::read('/etc/os-release');

        if ($raw !== null && preg_match('/^PRETTY_NAME="?([^"\n]+)"?/m', $raw, $m)) {
            return trim($m[1]);
        }

        return (string) ($fallback['os'] ?? php_uname('s').' '.php_uname('r'));
    }

    private static function uptime(): ?string
    {
        $raw = self::read('/proc/uptime');

        if ($raw === null) {
            return null;
        }

        $seconds = (int) (float) strtok($raw, ' ');
        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        if ($days > 0) {
            return $days.' day'.($days === 1 ? '' : 's').' '.$hours.' h';
        }

        return $hours > 0 ? $hours.' h '.$minutes.' min' : $minutes.' min';
    }

    private static function load(): ?string
    {
        try {
            $load = sys_getloadavg();

            if ($load === false) {
                return null;
            }

            return implode('  ', array_map(static fn ($v): string => number_format($v, 2), $load));
        } catch (Throwable) {
            return null;
        }
    }

    /** Returns null when the path does not exist or open_basedir hides it. */
    private static function read(string $path): ?string
    {
        try {
            $contents = @file_get_contents($path);

            return ($contents === false || $contents === '') ? null : $contents;
        } catch (Throwable) {
            return null;
        }
    }
}
