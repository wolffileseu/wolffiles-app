<?php

declare(strict_types=1);

namespace App\Console\Web\Commands;

use App\Console\Web\BaseCommand;
use App\Console\Web\ConsoleContext;
use App\Console\Web\Contracts\ArchiveGateway;
use App\Console\Web\Screen;

final class CdCommand extends BaseCommand
{
    public function __construct(private ArchiveGateway $archive) {}

    public static function name(): string
    {
        return 'cd';
    }

    public static function group(): string
    {
        return 'Archive';
    }

    public static function help(): string
    {
        return 'Change directory';
    }

    public static function usage(): ?string
    {
        return 'cd <folder> | cd .. | cd \\';
    }

    public function handle(array $args, ConsoleContext $context, Screen $out): void
    {
        $target = $this->arg($args);

        if ($target === null || $target === '.') {
            $out->line($context->cwdString());

            return;
        }

        if ($target === '..') {
            $context->up();

            return;
        }

        if ($target === '\\' || $target === '/') {
            $context->toRoot();

            return;
        }

        $name = mb_strtoupper($target);

        if (! $this->archive->isDirectory($context->relativePath(), $name)) {
            $out->error('The system cannot find the path specified.');

            return;
        }

        $context->into($name);
    }
}
