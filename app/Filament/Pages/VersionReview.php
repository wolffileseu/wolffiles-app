<?php

namespace App\Filament\Pages;

use App\Models\File;
use App\Support\VersionSuggestions;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/** Vorschläge, welche vorhandenen Dateien Versionen derselben Map sind (siehe VersionSuggestions). */
class VersionReview extends Page
{
    use \App\Filament\Concerns\TranslatesPageLabels;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-square-3-stack-3d';
    protected static string | \UnitEnum | null $navigationGroup = 'Files';
    protected static ?string $navigationLabel = 'Check versions';
    protected static ?string $title = 'Check versions';
    protected static ?int $navigationSort = 51;

    protected string $view = 'filament.pages.version-review';

    public const PER_PAGE = 20;

    public int $pageNo = 1;

    public static function canAccess(): bool
    {
        $u = auth()->user();

        return (bool) ($u?->hasRole('super_admin') || $u?->hasRole('admin'));
    }

    public function goTo(int $page): void
    {
        $this->pageNo = max(1, $page);
    }

    /** Die Nummern kommen aus dem Browser: nur was zusammen vorgeschlagen ist, wird angefasst. */
    public function joinFiles(array $ids, int $newest): void
    {
        abort_unless(static::canAccess(), 403);
        $ids = $this->suggested($ids);
        $count = in_array($newest, $ids, true) ? VersionSuggestions::join(File::findOrFail($newest), $ids) : 0;
        $count
            ? Notification::make()->title(__(':count versions joined.', ['count' => $count]))->success()->send()
            : Notification::make()->title(__('This suggestion is no longer valid.'))->warning()->send();
    }

    public function dismissFiles(array $ids): void
    {
        abort_unless(static::canAccess(), 403);
        $ids = $this->suggested($ids);
        $ids && VersionSuggestions::dismiss($ids, auth()->id())
            ? Notification::make()->title(__('Remembered.'))->success()->send()
            : Notification::make()->title(__('This suggestion is no longer valid.'))->warning()->send();
    }

    /** @return list<int> leer, wenn die Dateien nicht (mehr) zusammen in einem Vorschlag stehen */
    private function suggested(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($ids, 'is_scalar'))));
        foreach (count($ids) > 1 ? VersionSuggestions::groups() : [] as $group) {
            if (! array_diff($ids, array_merge(...$group))) {
                return $ids;
            }
        }

        return [];
    }

    protected function getViewData(): array
    {
        $groups = VersionSuggestions::groups();
        $pages = max(1, (int) ceil(count($groups) / self::PER_PAGE));
        $this->pageNo = min($this->pageNo, $pages);
        $shown = array_slice($groups, ($this->pageNo - 1) * self::PER_PAGE, self::PER_PAGE);

        // Je Familie ihre Spitze, in der Reihenfolge der Listen: späteste Erscheinung, dann Upload
        $files = File::whereIn('id', array_merge([], ...array_merge([], ...$shown)))->with('category.parent')->orderByRaw(File::versionOrder())
            ->get(['id', 'family_id', 'title', 'slug', 'version', 'file_name', 'file_size', 'map_name', 'game', 'category_id', 'original_author', 'released', 'released_approx', 'download_count', 'created_at']);
        $items = array_map(function (array $group) use ($files) {
            $size = [];
            $heads = array_map(function (array $ids) use ($files, &$size) {
                $head = $files->first(fn (File $f) => in_array($f->id, $ids, true));
                $size[$head?->id] = count($ids);

                return $head?->id;
            }, $group);

            // Nicht die Familienspitze bevorzugen, sondern das Alter entscheiden lassen; geändert wird es mit einem Klick
            return ['files' => $files->whereIn('id', $heads)->sortBy([['released', 'desc'], ['id', 'desc']])->values(), 'size' => $size];
        }, $shown);

        return ['items' => array_filter($items, fn ($i) => $i['files']->count() > 1), 'total' => count($groups), 'pages' => $pages, 'page' => $this->pageNo];
    }
}
