<?php

declare(strict_types=1);

namespace App\Console\Web\Commands;

use App\Console\Web\BaseCommand;
use App\Console\Web\ConsoleContext;
use App\Console\Web\Gateways\TrackerGateway;
use App\Console\Web\Screen;

final class MapCommand extends BaseCommand
{
    public function __construct(private TrackerGateway $tracker) {}

    public static function name(): string
    {
        return 'map';
    }

    public static function group(): string
    {
        return 'Live tracker';
    }

    public static function help(): string
    {
        return 'Map statistics and 3D preview';
    }

    public static function usage(): ?string
    {
        return 'map <name>';
    }

    public function handle(array $args, ConsoleContext $context, Screen $out): void
    {
        $name = mb_strtolower($this->rest($args));

        if ($name === '') {
            $out->warn('Usage: map <name>   e.g. map supply');

            return;
        }

        $map = $this->tracker->map($name);

        if ($map === null) {
            $out->error('No tracker statistics on record for "'.$name.'".');
            $out->hint('The map may exist in the archive but has not been played on a tracked server.');

            return;
        }

        $out->head($map['name'])->blank()
            ->raw('  Servers      '.Screen::c('Y', number_format($map['servers'])).' have run it')
            ->raw('  Players      '.Screen::c('Y', number_format($map['players'])).' unique')
            ->raw('  Rounds       '.Screen::c('Y', number_format($map['sessions'])))
            ->raw('  Time played  '.Screen::c('Y', number_format($map['hours']).' h'))
            ->raw('  Peak         '.Screen::c('Y', (string) $map['peak']).' at once');

        if ($map['last_seen']) {
            $out->raw('  Last played  '.Screen::c('a', $map['last_seen']));
        }

        $out->blank()->link(
            rtrim((string) config('console.site_url'), '/').'/bsp/'.rawurlencode($map['name']),
            'Open the 3D preview in the BSP viewer'
        );
    }
}
