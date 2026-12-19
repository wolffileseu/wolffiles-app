<?php

declare(strict_types=1);

namespace App\Console\Web\Commands;

use App\Console\Web\BaseCommand;
use App\Console\Web\ConsoleContext;
use App\Console\Web\Gateways\TrackerGateway;
use App\Console\Web\Screen;

final class ConnectCommand extends BaseCommand
{
    public function __construct(private TrackerGateway $tracker) {}

    public static function name(): string
    {
        return 'connect';
    }

    public static function group(): string
    {
        return 'Live tracker';
    }

    public static function help(): string
    {
        return 'Join a server';
    }

    public static function usage(): ?string
    {
        return 'connect <n|ip>';
    }

    public function handle(array $args, ConsoleContext $context, Screen $out): void
    {
        $key = $this->arg($args);

        if ($key === null) {
            $out->warn('Run servers first, then use the number.');

            return;
        }

        $server = $this->tracker->server($key);

        if ($server === null) {
            $out->error('Server not found.');

            return;
        }

        $scheme = mb_strtoupper((string) ($server['game'] ?? 'ET')) === 'RTCW' ? 'rtcw' : 'et';

        $out->raw('Connecting to '.Screen::c('W', (string) $server['name']).' …')
            ->link($scheme.'://'.$server['address'], $scheme.'://'.$server['address'])
            ->hint('Your client has to be registered for that protocol handler.');
    }
}
