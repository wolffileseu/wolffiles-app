<?php

declare(strict_types=1);

namespace App\Console\Web\Commands;

use App\Console\Web\BaseCommand;
use App\Console\Web\ConsoleContext;
use App\Console\Web\Gateways\TrackerGateway;
use App\Console\Web\Screen;

final class TopCommand extends BaseCommand
{
    public function __construct(private TrackerGateway $tracker) {}

    public static function name(): string
    {
        return 'top';
    }

    public static function aliases(): array
    {
        return ['leaderboard'];
    }

    public static function group(): string
    {
        return 'Live tracker';
    }

    public static function help(): string
    {
        return 'Leaderboard by ELO, rank, kills or time';
    }

    public static function usage(): ?string
    {
        return 'top [elo|rank|kills|time]';
    }

    public function handle(array $args, ConsoleContext $context, Screen $out): void
    {
        $by = mb_strtolower($this->arg($args) ?? 'elo');
        $players = $this->tracker->top($by, 15);

        if ($players === []) {
            $out->error('The leaderboard is empty right now.');

            return;
        }

        $unit = match ($by) {
            'kills' => 'KILLS',
            'time' => 'MINUTES',
            'rank' => 'ELO · 30 DAYS',
            default => 'ELO',
        };

        $rows = [Screen::c('sel', Screen::pad('   #  PLAYER                             '.$unit, 66))];

        foreach ($players as $index => $player) {
            $rows[] = '  '.Screen::c($index < 3 ? 'Y' : 'a', Screen::lpad((string) ($index + 1), 2).'.').' '
                .Screen::c('W', Screen::pad((string) $player['name'], 30))
                .Screen::c('C', Screen::lpad(number_format($player['value']), 12))
                .Screen::c('d', Screen::lpad($player['hours'].' h', 10))
                .Screen::pad('', 8);
        }

        $rows[] = Screen::pad('', 66);

        $out->panel('LEADERBOARD · '.mb_strtoupper($by), $rows)
            ->hint('top elo · top rank · top kills · top time');
    }
}
