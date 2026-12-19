<?php

declare(strict_types=1);

namespace App\Console\Web;

use App\Console\Web\Contracts\ConsoleCommand;

abstract class BaseCommand implements ConsoleCommand
{
    public static function aliases(): array
    {
        return [];
    }

    public static function group(): string
    {
        return 'System';
    }

    public static function usage(): ?string
    {
        return null;
    }

    public static function role(): ?string
    {
        return null;
    }

    /** Convenience: first argument, lowercased, or null. */
    protected function arg(array $args, int $index = 0): ?string
    {
        $value = $args[$index] ?? null;

        return ($value === null || $value === '') ? null : $value;
    }

    protected function rest(array $args, int $from = 0): string
    {
        return trim(implode(' ', array_slice($args, $from)));
    }
}
