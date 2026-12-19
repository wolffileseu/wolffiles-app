<?php

declare(strict_types=1);

namespace App\Console\Web\Commands;

use App\Console\Web\BaseCommand;
use App\Console\Web\ConsoleContext;
use App\Console\Web\ConsoleRegistry;
use App\Console\Web\Screen;

final class HelpCommand extends BaseCommand
{
    public function __construct(private ConsoleRegistry $registry) {}

    public static function name(): string
    {
        return 'help';
    }

    public static function aliases(): array
    {
        return ['?'];
    }

    public static function help(): string
    {
        return 'This overview, or help <command>';
    }

    public static function usage(): ?string
    {
        return 'help [command]';
    }

    public function handle(array $args, ConsoleContext $context, Screen $out): void
    {
        if ($name = $this->arg($args)) {
            $class = $this->registry->find($name);

            if ($class === null || ! $this->registry->permitted($class, $context)) {
                $out->error('Unknown command.');

                return;
            }

            $out->raw(Screen::c('W', $class::name()).'  '.Screen::c('a', $class::help()));

            if ($usage = $class::usage()) {
                $out->hint('Usage: '.$usage);
            }

            if ($class::aliases() !== []) {
                $out->hint('Also: '.implode(', ', $class::aliases()));
            }

            return;
        }

        $out->head('WolfDOS 6.22 — command reference');

        foreach ($this->registry->grouped($context) as $group => $classes) {
            $out->blank()->line($group, 'Y');

            foreach ($classes as $class) {
                $out->raw('  '.Screen::c('W', Screen::pad($class::name(), 11)).Screen::c('a', $class::help()));
            }
        }

        $out->blank()->hint('Anything unrecognised goes to the assistant. help <command> for details.');
    }
}
