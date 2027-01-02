<?php

namespace App\Filament\Pages;

use App\Models\OmnibotSubmission;
use App\Services\Omnibot\Library;
use App\Services\OmnibotWaypointService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Artisan;
use Livewire\Attributes\Locked;
use Throwable;

/** Wegpunkte aus Uploads ansehen und freigeben; erst danach gehen sie auf GitHub und in die Sammlung. */
class OmnibotReview extends Page
{
    use \App\Filament\Concerns\TranslatesPageLabels;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-map';
    protected static string | \UnitEnum | null $navigationGroup = 'Files';
    protected static ?string $navigationLabel = 'Bot waypoints';
    protected static ?string $title = 'Bot waypoints';
    protected static ?int $navigationSort = 52;

    protected string $view = 'filament.pages.omnibot-review';

    private const PER_PAGE = 20;

    /** Karteikarte => Zustände */
    private const TABS = ['open' => OmnibotSubmission::OPEN, 'invalid' => ['invalid'], 'published' => ['published'], 'rejected' => ['rejected']];

    #[Locked]
    public string $tab = 'open';

    #[Locked]
    public int $pageNo = 1;

    /** Aufgeklapptes Skript: Nummer und Dateiname */
    #[Locked]
    public ?int $openId = null;

    #[Locked]
    public ?string $openName = null;

    /** @var list<int|string> */
    public array $selected = [];

    public static function canAccess(): bool
    {
        $u = auth()->user();

        return (bool) ($u?->hasRole('super_admin') || $u?->hasRole('admin'));
    }

    public static function getNavigationBadge(): ?string
    {
        try {
            $n = OmnibotSubmission::whereIn('status', OmnibotSubmission::OPEN)->count();
        } catch (Throwable) {
            return null;
        }

        return $n ? (string) $n : null;
    }

    public function show(string $tab): void
    {
        $this->tab = isset(self::TABS[$tab]) ? $tab : 'open';
        $this->pageNo = 1;
        $this->selected = [];
        $this->openId = null;
    }

    public function goTo(int $page): void
    {
        $this->pageNo = max(1, $page);
        $this->selected = [];
        $this->openId = null;
    }

    public function read(int $id, string $name): void
    {
        $same = $this->openId === $id && $this->openName === $name;
        [$this->openId, $this->openName] = $same ? [null, null] : [$id, $name];
    }

    public function approve(array $ids, OmnibotWaypointService $service): void
    {
        $ids = $this->ids($ids);
        $error = $ids ? $this->attempt(fn () => $service->approve($ids, auth()->id())) : __('Nothing selected.');
        $this->selected = [];
        $error
            ? Notification::make()->title(__('Not published'))->body($error)->danger()->persistent()->send()
            : Notification::make()->title(__('Published on GitHub and on the website.'))->success()->send();
    }

    public function reject(array $ids, OmnibotWaypointService $service): void
    {
        $ids = $this->ids($ids);
        $error = $this->attempt(function () use ($ids, $service) {
            $service->reject($ids, auth()->id());

            return null;
        });
        $this->selected = [];
        $error
            ? Notification::make()->title($error)->danger()->send()
            : Notification::make()->title(__('Rejected. The same files will not be suggested again.'))->success()->send();
    }

    public function reopen(int $id, OmnibotWaypointService $service): void
    {
        abort_unless(static::canAccess(), 403);
        $service->reopen($id);
    }

    public function syncNow(): void
    {
        abort_unless(static::canAccess(), 403);
        Artisan::queue('omnibot:sync', ['--pull' => true]);
        Notification::make()->title(__('The sync is running. Reload the page in about a minute.'))->success()->send();
    }

    /** @return list<int> */
    private function ids(array $ids): array
    {
        abort_unless(static::canAccess(), 403);

        return array_slice(array_values(array_unique(array_map('intval', array_filter($ids, 'is_scalar')))), 0, OmnibotWaypointService::MAX_APPROVE);
    }

    private function attempt(callable $fn): ?string
    {
        try {
            return $fn();
        } catch (Throwable $e) {
            report($e);

            return \App\Services\Omnibot\GitHub::clean($e->getMessage());
        }
    }

    protected function getViewData(): array
    {
        $library = app(Library::class);
        $query = OmnibotSubmission::whereIn('status', self::TABS[$this->tab]);
        $total = (clone $query)->count();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $this->pageNo = min($this->pageNo, $pages);
        $items = $query->with('file:id,title,slug')->orderByDesc('id')->forPage($this->pageNo, self::PER_PAGE)->get();
        $item = $items->firstWhere('id', $this->openId);
        $name = $item && in_array($this->openName, array_column($item->files, 'name'), true) && str_ends_with(strtolower((string) $this->openName), '.gm') ? $this->openName : null;

        return [
            'items' => $items,
            'now' => $items->mapWithKeys(fn ($s) => [$s->id => $library->find($s->game, $s->map)]),
            'pages' => $pages, 'page' => $this->pageNo,
            'text' => $name ? mb_convert_encoding((string) $library->read($item->folder().'/'.$name), 'UTF-8', 'ISO-8859-1') : null,
            'status' => $status = app(OmnibotWaypointService::class)->status(),
            'tabs' => collect(self::TABS)->map(fn ($states) => array_sum(array_map(fn ($s) => $status['counts'][$s] ?? 0, $states))),
        ];
    }
}
