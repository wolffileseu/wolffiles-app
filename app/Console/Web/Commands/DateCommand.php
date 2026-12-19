<?php

declare(strict_types=1);

namespace App\Console\Web\Commands;

use App\Console\Web\BaseCommand;
use App\Console\Web\ConsoleContext;
use App\Console\Web\Screen;
use Illuminate\Support\Carbon;

final class DateCommand extends BaseCommand
{
    public static function name(): string
    {
        return 'date';
    }

    public static function help(): string
    {
        return 'Show the date';
    }

    public function handle(array $args, ConsoleContext $context, Screen $out): void
    {
        $out->line('Current date: '.Carbon::now()->format('D d M Y'));
    }
}
