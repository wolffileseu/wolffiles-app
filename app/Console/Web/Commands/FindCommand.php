<?php

declare(strict_types=1);

namespace App\Console\Web\Commands;

use App\Console\Web\BaseCommand;
use App\Console\Web\ConsoleContext;
use App\Console\Web\Contracts\ArchiveGateway;
use App\Console\Web\Screen;

final class FindCommand extends BaseCommand
{
    public function __construct(private ArchiveGateway $archive) {}

    public static function name(): string
    {
        return 'find';
    }

    public static function aliases(): array
    {
        return ['search'];
    }

    public static function group(): string
    {
        return 'Archive';
    }

    public static function help(): string
    {
        return 'Search the whole archive';
    }

    public static function usage(): ?string
    {
        return 'find <term>';
    }

    public function handle(array $args, ConsoleContext $context, Screen $out): void
    {
        $term = $this->rest($args);

        if (mb_strlen($term) < 2) {
            $out->warn('Usage: find <term>   (at least two characters)');

            return;
        }

        $hits = $this->archive->search($term);

        if ($hits === []) {
            $out->error('No matches for "'.$term.'".');

            return;
        }

        $out->raw(Screen::c('W', count($hits).' match(es)'))->blank();

        foreach ($hits as $hit) {
            $path = 'C:\\WOLFFILES'.($hit['path'] === [] ? '' : '\\'.implode('\\', $hit['path'])).'\\'.$hit['node']->name;

            $out->raw('  '.Screen::c('C', $path).'  '.Screen::c('d', number_format($hit['node']->size).' B'));
        }
    }
}
