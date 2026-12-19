<?php

declare(strict_types=1);

namespace App\Console\Web\Gateways;

use App\Console\Web\ArchiveNode;
use App\Console\Web\Contracts\ArchiveGateway;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Reads the real archive out of the database.
 *
 * Table and column names come from config('console.archive'), so a schema
 * change is a config change. Every query is cached briefly because the console
 * hits it on every DIR.
 */
final class EloquentArchiveGateway implements ArchiveGateway
{
    private array $cfg;

    public function __construct()
    {
        $this->cfg = config('console.archive');
    }

    public function list(array $path): array
    {
        $key = 'wolfdos:list:'.md5(implode('/', $path));

        return Cache::remember($key, $this->ttl(), function () use ($path) {
            $parent = $this->categoryIdFor($path);

            if ($path !== [] && $parent === null) {
                return [];
            }

            $nodes = [];
            $c = $this->cfg['categories'];

            foreach ($this->childCategories($parent) as $row) {
                $nodes[] = ArchiveNode::dir(
                    $this->dosName((string) $row->{$c['name']}, false),
                    $this->dosDate($row->{$c['date']} ?? null),
                    $row->{$c['key']},
                );
            }

            foreach ($this->filesIn($parent) as $row) {
                $nodes[] = $this->toNode($row);
            }

            return $nodes;
        });
    }

    public function find(array $path, string $name): ?ArchiveNode
    {
        $name = mb_strtoupper($name);

        foreach ($this->list($path) as $node) {
            if ($node->name === $name) {
                return $node;
            }
        }

        return null;
    }

    public function isDirectory(array $path, string $name): bool
    {
        return (bool) $this->find($path, $name)?->isDirectory;
    }

    public function search(string $term, int $limit = 50): array
    {
        $term = trim($term);

        if (mb_strlen($term) < 2) {
            return [];
        }

        $key = 'wolfdos:find:'.md5(mb_strtolower($term)).':'.$limit;

        return Cache::remember($key, $this->ttl(), function () use ($term, $limit) {
            $f = $this->cfg['files'];

            $rows = $this->fileQuery()
                ->where(function (Builder $q) use ($f, $term): void {
                    $q->where($f['name'], 'like', '%'.$term.'%')
                        ->orWhere($f['title'], 'like', '%'.$term.'%');
                })
                ->orderByDesc($f['date'])
                ->limit($limit)
                ->get();

            $results = [];

            foreach ($rows as $row) {
                $results[] = [
                    'path' => $this->pathForCategory($row->{$f['category']} ?? null),
                    'node' => $this->toNode($row),
                ];
            }

            return $results;
        });
    }

    public function totals(): array
    {
        return Cache::remember('wolfdos:totals', 900, function () {
            $f = $this->cfg['files'];

            if (! Schema::hasTable($f['table'])) {
                return ['files' => 0, 'bytes' => 0];
            }

            return [
                'files' => (int) $this->fileQuery()->count(),
                'bytes' => (int) $this->fileQuery()->sum($f['size']),
            ];
        });
    }

    private function toNode(object $row): ArchiveNode
    {
        $f = $this->cfg['files'];

        $name = (string) ($row->{$f['name']} ?? '');

        if ($name === '') {
            $name = (string) ($row->{$f['title']} ?? 'UNNAMED');
        }

        $readme = $f['readme'] ?? null;

        return ArchiveNode::file(
            name: $this->dosName($name, true),
            size: (int) ($row->{$f['size']} ?? 0),
            date: $this->dosDate($row->{$f['date']} ?? null),
            url: $this->downloadUrl($row),
            body: ($readme && ! empty($row->{$readme})) ? (string) $row->{$readme} : null,
            model: $row->{$f['key']},
        );
    }

    /** Base query with every visibility filter already applied. */
    private function fileQuery(): Builder
    {
        $f = $this->cfg['files'];

        $query = DB::table($f['table']);

        foreach ($f['filters'] ?? [] as $column => $value) {
            $query->where($column, $value);
        }

        foreach ($f['not_null'] ?? [] as $column) {
            if (Schema::hasColumn($f['table'], $column)) {
                $query->whereNotNull($column);
            }
        }

        foreach ($f['null'] ?? [] as $column) {
            if (Schema::hasColumn($f['table'], $column)) {
                $query->whereNull($column);
            }
        }

        return $query;
    }

    private function categoryQuery(): Builder
    {
        $c = $this->cfg['categories'];

        $query = DB::table($c['table']);

        foreach ($c['filters'] ?? [] as $column => $value) {
            if (Schema::hasColumn($c['table'], $column)) {
                $query->where($column, $value);
            }
        }

        return $query;
    }

    /** @param  list<string>  $path */
    private function categoryIdFor(array $path): mixed
    {
        $c = $this->cfg['categories'];
        $parent = null;

        foreach ($path as $segment) {
            $row = $this->categoryQuery()
                ->when($parent === null,
                    fn (Builder $q) => $q->whereNull($c['parent']),
                    fn (Builder $q) => $q->where($c['parent'], $parent))
                ->get()
                ->first(fn ($r) => $this->dosName((string) $r->{$c['name']}, false) === mb_strtoupper($segment));

            if ($row === null) {
                return null;
            }

            $parent = $row->{$c['key']};
        }

        return $parent;
    }

    private function childCategories(mixed $parent): iterable
    {
        $c = $this->cfg['categories'];

        return $this->categoryQuery()
            ->when($parent === null,
                fn (Builder $q) => $q->whereNull($c['parent']),
                fn (Builder $q) => $q->where($c['parent'], $parent))
            ->orderBy($c['order'] ?? $c['name'])
            ->orderBy($c['name'])
            ->get();
    }

    private function filesIn(mixed $category): iterable
    {
        if ($category === null) {
            return [];
        }

        $f = $this->cfg['files'];

        return $this->fileQuery()
            ->where($f['category'], $category)
            ->orderBy($f['order'] ?? $f['name'])
            ->limit($this->cfg['max_rows'])
            ->get();
    }

    /** @return list<string> */
    private function pathForCategory(mixed $categoryId): array
    {
        if ($categoryId === null) {
            return [];
        }

        $c = $this->cfg['categories'];
        $segments = [];
        $guard = 0;

        while ($categoryId !== null && $guard++ < 10) {
            $row = DB::table($c['table'])->where($c['key'], $categoryId)->first();

            if ($row === null) {
                break;
            }

            array_unshift($segments, $this->dosName((string) $row->{$c['name']}, false));
            $categoryId = $row->{$c['parent']};
        }

        return $segments;
    }

    private function downloadUrl(object $row): ?string
    {
        $f = $this->cfg['files'];

        if (($this->cfg['download_mode'] ?? 'page') === 'direct') {
            $path = (string) ($row->{$f['path']} ?? '');

            if ($path === '') {
                return null;
            }

            return rtrim((string) config('console.download_base'), '/').'/'.ltrim($path, '/');
        }

        $slug = $row->{$f['slug']} ?? $row->{$f['key']};

        return rtrim((string) config('console.site_url'), '/')
            .$this->cfg['page_path']
            .rawurlencode((string) $slug);
    }

    /** Turn "ET Legacy 2.83.zip" into "ET_LEGACY_2.83.ZIP". */
    private function dosName(string $name, bool $keepExtension): string
    {
        $name = trim($name);

        if (! $keepExtension) {
            $name = pathinfo($name, PATHINFO_FILENAME);
        }

        $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name) ?? $name;
        $name = preg_replace('/_+/', '_', $name) ?? $name;
        $name = mb_strtoupper(trim($name, '_'));

        return $name === '' ? 'UNNAMED' : $name;
    }

    private function dosDate(mixed $value): ?string
    {
        if (empty($value)) {
            return null;
        }

        try {
            return Carbon::parse($value)->format('d-m-y');
        } catch (Throwable) {
            return null;
        }
    }

    private function ttl(): int
    {
        return (int) config('console.cache_ttl', 60);
    }
}
