<?php

declare(strict_types=1);

namespace App\Console\Web\Commands;

use App\Console\Web\BaseCommand;
use App\Console\Web\ConsoleContext;
use App\Console\Web\Contracts\ArchiveGateway;
use App\Console\Web\Screen;

final class GetCommand extends BaseCommand
{
    public function __construct(private ArchiveGateway $archive) {}

    public static function name(): string
    {
        return 'get';
    }

    public static function aliases(): array
    {
        return ['download'];
    }

    public static function group(): string
    {
        return 'Archive';
    }

    public static function help(): string
    {
        return 'Download a file';
    }

    public static function usage(): ?string
    {
        return 'get <file>';
    }

    public function handle(array $args, ConsoleContext $context, Screen $out): void
    {
        $name = $this->arg($args);

        if ($name === null) {
            $out->warn('Usage: get <file>');

            return;
        }

        $node = $this->archive->find($context->relativePath(), mb_strtoupper($name));

        if ($node === null || $node->isDirectory) {
            $out->error('File not found.');

            return;
        }

        if ($node->url === null) {
            $out->error('That file has no download URL on record.');

            return;
        }

        $out->raw(Screen::c('G', 'Ready.').' '.e(number_format($node->size)).' bytes')
            ->link($node->url, $node->name)
            ->meta(['progress' => ['label' => 'Transferring '.$node->name]]);
    }
}
