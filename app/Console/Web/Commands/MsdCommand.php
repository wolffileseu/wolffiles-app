<?php

declare(strict_types=1);

namespace App\Console\Web\Commands;

use App\Console\Web\BaseCommand;
use App\Console\Web\ConsoleContext;
use App\Console\Web\Contracts\ArchiveGateway;
use App\Console\Web\Gateways\TrackerGateway;
use App\Console\Web\Screen;
use App\Console\Web\ServerInfo;
use Throwable;

/**
 * Microsoft Diagnostics, except the machine it reports on is the web server.
 */
final class MsdCommand extends BaseCommand
{
    public function __construct(
        private ArchiveGateway $archive,
        private TrackerGateway $tracker,
    ) {}

    public static function name(): string
    {
        return 'msd';
    }

    public static function aliases(): array
    {
        return ['sysinfo'];
    }

    public static function help(): string
    {
        return 'Diagnostics for the Wolffiles machine';
    }

    public function handle(array $args, ConsoleContext $context, Screen $out): void
    {
        $m = ServerInfo::boot();

        $rows = [];

        // Every value goes through this, so a null from an unreadable /proc
        // file can never reach Screen::pad().
        $row = function (string $key, mixed $value, string $class = 'W') use (&$rows): void {
            $text = match (true) {
                $value === null, $value === '' => '—',
                is_bool($value) => $value ? 'yes' : 'no',
                default => (string) $value,
            };

            $rows[] = '  '.Screen::c('a', Screen::pad($key, 19))
                .Screen::c($class, Screen::pad($text, 45));
        };

        $row('Computer', $m['host'] ?? null);
        $row('Processor', $m['cpu'] ?? null);

        if (! empty($m['cpu_detail'])) {
            $row('', $m['cpu_detail'], 'd');
        }

        $row('Memory', ($m['memGB'] ?? 0) > 0
            ? $m['memGB'].' GB installed'
                .(($m['memFreeGB'] ?? 0) > 0 ? ' · '.$m['memFreeGB'].' GB available' : '')
            : null);

        $row('Operating System', $m['os'] ?? null);
        $row('Kernel', trim(($m['kernel'] ?? '').' · '.($m['arch'] ?? ''), ' ·') ?: null);
        $row('PHP', $m['php'] ?? null);
        $row('Uptime', $m['uptime'] ?? null);
        $row('Load average', $m['load'] ?? null);

        $rows[] = Screen::pad('', 66);

        [$files, $gb] = $this->archiveTotals();
        $row('Archive', $files !== null ? number_format($files).' files · '.$gb.' GB' : null);
        $row('Tracker', $this->serverCount());

        if (empty($m['live'])) {
            $rows[] = Screen::pad('', 66);
            $rows[] = '  '.Screen::c('d', Screen::pad('/proc is hidden by open_basedir, so processor and', 64));
            $rows[] = '  '.Screen::c('d', Screen::pad('memory come from config/console.php.', 64));
        }

        $out->panel('MSD · SYSTEM DIAGNOSTICS', $rows)
            ->hint('client reports the machine you are sitting at instead.');
    }

    /** @return array{0: int|null, 1: string} */
    private function archiveTotals(): array
    {
        try {
            $totals = $this->archive->totals();

            return [
                (int) ($totals['files'] ?? 0),
                number_format(($totals['bytes'] ?? 0) / 1073741824, 1),
            ];
        } catch (Throwable $e) {
            report($e);

            return [null, '0'];
        }
    }

    private function serverCount(): ?string
    {
        try {
            return count($this->tracker->servers()).' servers online';
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}
