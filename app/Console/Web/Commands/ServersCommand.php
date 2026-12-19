<?php

declare(strict_types=1);

namespace App\Console\Web\Commands;

use App\Console\Web\BaseCommand;
use App\Console\Web\ConsoleContext;
use App\Console\Web\Gateways\TrackerGateway;
use App\Console\Web\Screen;

final class ServersCommand extends BaseCommand
{
    /** Columns inside the panel, adding up to 66. */
    private const W_INDEX = 3;

    private const W_BAR = 6;

    private const W_NAME = 23;

    private const W_MAP = 17;

    private const W_SLOTS = 8;

    private const W_MOD = 9;

    private const DEFAULT_ROWS = 20;

    public function __construct(private TrackerGateway $tracker) {}

    public static function name(): string
    {
        return 'servers';
    }

    public static function aliases(): array
    {
        return ['srv'];
    }

    public static function group(): string
    {
        return 'Live tracker';
    }

    public static function help(): string
    {
        return 'Live server list';
    }

    public static function usage(): ?string
    {
        return 'servers [et|rtcw|all]';
    }

    public function handle(array $args, ConsoleContext $context, Screen $out): void
    {
        $argument = mb_strtolower($this->arg($args) ?? '');

        // A bare number is almost always someone reaching for connect.
        if ($argument !== '' && ctype_digit($argument)) {
            $out->warn('servers takes a game, not a number.')
                ->hint('Did you mean: connect '.$argument);

            return;
        }

        $showAll = $argument === 'all';
        $filter = ($showAll || $argument === '') ? null : $argument;

        $servers = $this->tracker->servers($filter);

        if ($servers === []) {
            $out->error($filter === null
                ? 'No servers reported by the tracker right now.'
                : 'No '.mb_strtoupper($filter).' servers online right now.');

            return;
        }

        $total = count($servers);
        $shown = $showAll ? $servers : array_slice($servers, 0, self::DEFAULT_ROWS);

        $rows = [Screen::c('sel', Screen::pad(
            $this->columns('#', 'SERVER', 'MAP', 'PLAYERS', 'MOD'), 66
        ))];

        foreach ($shown as $index => $server) {
            $rows[] = $this->row($index + 1, $server);
        }

        $rows[] = Screen::pad('', 66);

        $title = 'TRACKER · LIVE'.($filter ? ' · '.mb_strtoupper($filter) : '');

        $out->panel($title, $rows);

        if (! $showAll && $total > self::DEFAULT_ROWS) {
            $out->hint(sprintf(
                'Showing %d of %d. servers all lists them all.',
                count($shown),
                $total
            ));
        }

        $out->hint('connect <n> launches the client · servers et | servers rtcw to filter');
    }

    /** Header layout, kept in one place so the row below cannot drift. */
    private function columns(string $i, string $name, string $map, string $slots, string $mod): string
    {
        return Screen::pad($i, self::W_INDEX + self::W_BAR)
            .Screen::pad($name, self::W_NAME)
            .Screen::pad($map, self::W_MAP)
            .Screen::lpad($slots, self::W_SLOTS)
            .' '.Screen::pad($mod, self::W_MOD);
    }

    private function row(int $number, array $server): string
    {
        $players = (int) $server['players'];
        $max = max(1, (int) $server['max']);

        $filled = $players === 0 ? 0 : max(1, (int) round($players / $max * 5));

        $bar = $players === 0
            ? Screen::c('d', Screen::pad('----', 5))
            : Screen::c($players >= $max ? 'R' : 'G',
                Screen::pad(str_repeat('#', $filled), 5));

        return Screen::c('d', Screen::lpad((string) $number, 2)).' '
            .$bar.' '
            .Screen::c('W', Screen::pad($this->clip((string) $server['name'], self::W_NAME), self::W_NAME))
            .Screen::c('C', Screen::pad($this->clip((string) $server['map'], self::W_MAP), self::W_MAP))
            .Screen::c('Y', Screen::lpad($players.'/'.$max, self::W_SLOTS))
            .' '.Screen::c('a', Screen::pad($this->clip((string) $server['mod'], self::W_MOD), self::W_MOD));
    }

    /**
     * Cut to width and always leave one blank column, so a long name can
     * never run into the next field.
     */
    private function clip(string $text, int $width): string
    {
        $limit = $width - 1;

        if (mb_strlen($text) <= $limit) {
            return $text;
        }

        return mb_substr($text, 0, $limit - 1).'~';
    }
}
