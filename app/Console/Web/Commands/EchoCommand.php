<?php

declare(strict_types=1);

namespace App\Console\Web\Commands;

use App\Console\Web\BaseCommand;
use App\Console\Web\ConsoleContext;
use App\Console\Web\Screen;

final class EchoCommand extends BaseCommand
{
    public static function name(): string
    {
        return 'echo';
    }

    public static function help(): string
    {
        return 'Print text';
    }

    public function handle(array $args, ConsoleContext $context, Screen $out): void
    {
        $text = $this->rest($args);

        $out->line($text === '' ? 'ECHO is on.' : $text);
    }
}
