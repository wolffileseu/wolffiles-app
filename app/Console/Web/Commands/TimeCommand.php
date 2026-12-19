<?php

declare(strict_types=1);

namespace App\Console\Web\Commands;

use App\Console\Web\BaseCommand;
use App\Console\Web\ConsoleContext;
use App\Console\Web\Screen;
use Illuminate\Support\Carbon;

final class TimeCommand extends BaseCommand
{
    public static function name(): string
    {
        return 'time';
    }

    public static function help(): string
    {
        return 'Show the server time';
    }

    public function handle(array $args, ConsoleContext $context, Screen $out): void
    {
        $out->line('Current time: '.Carbon::now()->format('H:i:s').' ('.config('app.timezone').')');
    }
}
