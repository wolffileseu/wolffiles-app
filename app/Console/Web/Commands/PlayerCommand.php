<?php

declare(strict_types=1);

namespace App\Console\Web\Commands;

use App\Console\Web\BaseCommand;
use App\Console\Web\ConsoleContext;
use App\Console\Web\Gateways\TrackerGateway;
use App\Console\Web\Screen;

final class PlayerCommand extends BaseCommand
{
    public function __construct(private TrackerGateway $tracker) {}

    public static function name(): string
    {
        return 'player';
    }

    public static function aliases(): array
    {
        return ['p'];
    }

    public static function group(): string
    {
        return 'Live tracker';
    }

    public static function help(): string
    {
        return 'Player profile with weapon stats';
    }

    public static function usage(): ?string
    {
        return 'player <name>';
    }

    public function handle(array $args, ConsoleContext $context, Screen $out): void
    {
        $name = $this->rest($args);

        if ($name === '') {
            $out->warn('Usage: player <name>');

            return;
        }

        $player = $this->tracker->player($name);

        if ($player === null) {
            $out->error('No player found for "'.$name.'".');

            return;
        }

        $title = $player['name'];

        if (! empty($player['country'])) {
            $title .= ' ['.$player['country'].']';
        }

        $out->raw(Screen::c('W', $title)
            .($player['verified'] ? ' '.Screen::c('C', 'verified') : '')
            .($player['last_seen'] ? ' '.Screen::c('d', 'last seen '.$player['last_seen']) : ''));

        $out->blank()
            ->raw('  ELO        '.Screen::c('Y', Screen::pad((string) $player['elo'], 10))
                .'Peak    '.Screen::c('a', (string) $player['elo_peak']))
            ->raw('  K/D        '.Screen::c('Y', Screen::pad((string) $player['kd'], 10))
                .'Kills   '.Screen::c('a', number_format($player['kills']).' / '.number_format($player['deaths']).' deaths'))
            ->raw('  Time       '.Screen::c('Y', Screen::pad($player['hours'].' h', 10))
                .'Level   '.Screen::c('a', (string) $player['level']))
            ->raw('  Sessions   '.Screen::c('a', number_format($player['sessions'])));

        $weapons = $this->tracker->weaponStats($player['id']);

        if ($weapons === []) {
            $out->blank()->hint('No weapon statistics recorded for this player yet.');

            return;
        }

        $out->blank()->line('  WEAPON              HITS      SHOTS   ACCURACY      HS', 'Y');

        foreach ($weapons as $weapon) {
            $accuracy = (float) $weapon['accuracy'];
            $filled = max(0, min(10, (int) round($accuracy / 10)));

            $out->raw(
                '  '.Screen::pad((string) $weapon['weapon'], 16)
                .Screen::lpad(number_format($weapon['hits']), 9)
                .Screen::lpad(number_format($weapon['shots']), 11).'   '
                .Screen::c('G', str_repeat('▓', $filled))
                .Screen::c('d', str_repeat('░', 10 - $filled))
                .Screen::lpad($accuracy.'%', 7)
                .Screen::c('d', Screen::lpad(number_format($weapon['headshots']), 8))
            );
        }
    }
}
