<?php

declare(strict_types=1);

namespace App\Console\Web\Commands;

use App\Console\Web\BaseCommand;
use App\Console\Web\ConsoleContext;
use App\Console\Web\Contracts\ArchiveGateway;
use App\Console\Web\Screen;

final class DirCommand extends BaseCommand
{
    public function __construct(private ArchiveGateway $archive) {}

    public static function name(): string
    {
        return 'dir';
    }

    public static function aliases(): array
    {
        return ['ls'];
    }

    public static function group(): string
    {
        return 'Archive';
    }

    public static function help(): string
    {
        return 'List directory contents';
    }

    public static function usage(): ?string
    {
        return 'dir [/w]';
    }

    public function handle(array $args, ConsoleContext $context, Screen $out): void
    {
        $nodes = $this->archive->list($context->relativePath());

        $out->raw(' Directory of '.Screen::c('W', $context->cwdString()))->blank();

        if (in_array('/w', array_map('mb_strtolower', $args), true)) {
            $this->wide($nodes, $out);

            return;
        }

        $dirs = $files = $bytes = 0;

        foreach ($nodes as $node) {
            if (! $node->isDirectory) {
                continue;
            }

            $dirs++;
            $out->raw(
                Screen::pad($node->displayDate(), 10).' '
                .Screen::c('Y', '<DIR>').'        '
                .Screen::c('W', $node->name)
            );
        }

        foreach ($nodes as $node) {
            if ($node->isDirectory) {
                continue;
            }

            $files++;
            $bytes += $node->size;
            $out->raw(
                Screen::pad($node->displayDate(), 10).'       '
                .Screen::lpad(number_format($node->size), 12).' '
                .Screen::c('C', $node->name)
            );
        }

        $totals = $this->archive->totals();

        $out->blank()
            ->line(Screen::lpad((string) $files, 10).' file(s) '.Screen::lpad(number_format($bytes), 18).' bytes')
            ->raw(Screen::lpad((string) $dirs, 10).' dir(s)  '
                .Screen::c('d', $this->human($totals['bytes'] ?? 0).' in the archive'));
    }

    private function wide(array $nodes, Screen $out): void
    {
        $line = '';

        foreach ($nodes as $index => $node) {
            $label = $node->isDirectory ? '['.$node->name.']' : $node->name;
            $line .= Screen::c($node->isDirectory ? 'Y' : 'C', Screen::pad($label, 22));

            if (($index + 1) % 3 === 0) {
                $out->raw($line);
                $line = '';
            }
        }

        if ($line !== '') {
            $out->raw($line);
        }
    }

    private function human(int $bytes): string
    {
        return $bytes > 0 ? number_format($bytes / 1073741824, 1).' GB' : 'unknown size';
    }
}
