<?php

declare(strict_types=1);

namespace App\Console\Web\Contracts;

use App\Console\Web\ArchiveNode;

/**
 * Everything the file commands need from the archive.
 *
 * Swap the binding in AppServiceProvider to move from the config-driven demo
 * tree to your own models without touching a single command.
 */
interface ArchiveGateway
{
    /**
     * Entries directly inside the given path.
     *
     * @param  list<string>  $path  e.g. ['ET', 'MAPS'], empty for the root
     * @return list<ArchiveNode>
     */
    public function list(array $path): array;

    /** @param  list<string>  $path */
    public function find(array $path, string $name): ?ArchiveNode;

    /** @param  list<string>  $path */
    public function isDirectory(array $path, string $name): bool;

    /**
     * Full-text search across the whole archive.
     *
     * @return list<array{path: list<string>, node: ArchiveNode}>
     */
    public function search(string $term, int $limit = 50): array;

    /** Total bytes and file count, for the status line. */
    public function totals(): array;
}
