<?php

declare(strict_types=1);

namespace App\Console\Web\Commands;

use App\Console\Web\BaseCommand;
use App\Console\Web\ConsoleContext;
use App\Console\Web\Contracts\ArchiveGateway;
use App\Console\Web\Gateways\TrackerGateway;
use App\Console\Web\Screen;

final class VerCommand extends BaseCommand
{
    public function __construct(
        private ArchiveGateway $archive,
        private TrackerGateway $tracker,
    ) {}

    public static function name(): string
    {
        return 'ver';
    }

    public static function help(): string
    {
        return 'Show the version';
    }

    public function handle(array $args, ConsoleContext $context, Screen $out): void
    {
        $totals = $this->archive->totals();
        $online = count($this->tracker->servers());

        $out->raw('WolfDOS Version '.e((string) config('console.version'))
                .'  '.Screen::c('d', '[Laravel '.app()->version().']'))
            ->raw('Archive '.e(number_format($totals['files'] ?? 0)).' files · '
                .e(number_format(($totals['bytes'] ?? 0) / 1073741824, 1)).' GB · tracker '
                .e((string) $online).' servers online');
    }
}
