<?php

declare(strict_types=1);

namespace App\Console\Web\Commands;

use App\Console\Web\BaseCommand;
use App\Console\Web\ConsoleContext;
use App\Console\Web\Contracts\ArchiveGateway;
use App\Console\Web\Screen;

final class TypeCommand extends BaseCommand
{
    public function __construct(private ArchiveGateway $archive) {}

    public static function name(): string
    {
        return 'type';
    }

    public static function aliases(): array
    {
        return ['cat'];
    }

    public static function group(): string
    {
        return 'Archive';
    }

    public static function help(): string
    {
        return 'Display a text file';
    }

    public static function usage(): ?string
    {
        return 'type <file>';
    }

    public function handle(array $args, ConsoleContext $context, Screen $out): void
    {
        $name = $this->arg($args);

        if ($name === null) {
            $out->warn('Usage: type <file>');

            return;
        }

        $node = $this->archive->find($context->relativePath(), mb_strtoupper($name));

        if ($node === null || $node->isDirectory || $node->body === null) {
            $out->error('File not found, or not a text format.');

            return;
        }

        $out->blank();

        foreach (preg_split('/\r?\n/', $node->body) ?: [] as $line) {
            $out->line($line, 'a');
        }

        $out->blank();
    }
}
