<?php

namespace App\Filament\Pages;

use App\Models\SymbolScanImage;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;

/**
 * Prüfliste für den Bild-Scan nach NS-Kennzeichen. Jede Entscheidung gilt für alle Dateien,
 * die dasselbe Bild enthalten, und setzt/entfernt files.has_historical_symbols.
 */
class SymbolReview extends Page
{
    use \App\Filament\Concerns\TranslatesPageLabels;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-eye';
    protected static string | \UnitEnum | null $navigationGroup = 'Files';
    protected static ?string $navigationLabel = 'Symbol-Prüfung';
    protected static ?string $title = 'Symbol-Prüfung (zeitgeschichtliche Kennzeichen)';
    protected static ?int $navigationSort = 50;

    protected string $view = 'filament.pages.symbol-review';

    public const PER_PAGE = 48;

    public string $status = 'pending';
    public int $pageNo = 1;
    public ?int $openId = null;

    public static function canAccess(): bool
    {
        $u = auth()->user();
        return (bool) ($u?->hasRole('super_admin') || $u?->hasRole('admin'));
    }

    /** Große Vorschau eines Treffers (Admin-only, nie öffentlich). */
    public static function previewResponse(int $id)
    {
        abort_unless(static::canAccess(), 403);
        $img = SymbolScanImage::query()->whereKey($id)->first(['id', 'preview', 'thumb']);
        abort_unless($img && ($img->preview || $img->thumb), 404);

        return response($img->preview ?: $img->thumb, 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    public static function getNavigationBadge(): ?string
    {
        $n = SymbolScanImage::where('status', 'pending')->count();
        return $n ? (string) $n : null;
    }

    public function setStatus(string $status): void
    {
        $this->status = in_array($status, ['pending', 'flagged', 'safe'], true) ? $status : 'pending';
        $this->pageNo = 1;
        $this->openId = null;
    }

    public function goTo(int $page): void
    {
        $this->pageNo = max(1, $page);
        $this->openId = null;
    }

    public function toggleOpen(int $id): void
    {
        $this->openId = $this->openId === $id ? null : $id;
    }

    public function decide(int $id, string $decision): void
    {
        $this->apply([$id], $decision);
    }

    /** Alle (noch offenen) Bilder dieser Seite als harmlos markieren. */
    public function pageSafe(): void
    {
        $ids = $this->query()->forPage($this->pageNo, self::PER_PAGE)->pluck('id')->all();
        $n = $this->apply($ids, 'safe', onlyPending: true);
        Notification::make()->title("{$n} Bilder als harmlos markiert")->success()->send();
    }

    private function apply(array $ids, string $decision, bool $onlyPending = false): int
    {
        if (! in_array($decision, ['flagged', 'safe', 'pending'], true) || ! $ids) return 0;

        $q = SymbolScanImage::whereIn('id', $ids);
        if ($onlyPending) $q->where('status', 'pending');
        $ids = $q->pluck('id')->all();
        if (! $ids) return 0;

        SymbolScanImage::whereIn('id', $ids)->update([
            'status' => $decision,
            'reviewed_by' => $decision === 'pending' ? null : auth()->id(),
            'reviewed_at' => $decision === 'pending' ? null : now(),
        ]);
        $files = DB::table('symbol_scan_occurrences')->whereIn('image_id', $ids)->pluck('file_id')->all();
        SymbolScanImage::syncFileFlags($files);

        return count($ids);
    }

    private function query()
    {
        return SymbolScanImage::query()->where('status', $this->status)->orderByDesc('score')->orderBy('id');
    }

    protected function getViewData(): array
    {
        $total = $this->query()->count();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        if ($this->pageNo > $pages) $this->pageNo = $pages;

        $items = $this->query()->forPage($this->pageNo, self::PER_PAGE)
            ->select(['id', 'hash', 'sample_path', 'score', 'geo_score', 'clip_score', 'label', 'source', 'status', 'thumb'])
            ->withCount('occurrences')->get();

        $open = null;
        if ($this->openId) {
            $open = DB::table('symbol_scan_occurrences as o')->join('files as f', 'f.id', '=', 'o.file_id')
                ->where('o.image_id', $this->openId)
                ->orderBy('f.title')->limit(200)
                ->get(['f.id', 'f.title', 'f.slug', 'f.game', 'o.path']);
        }

        return [
            'items' => $items,
            'total' => $total,
            'pages' => $pages,
            'page' => $this->pageNo,
            'counts' => SymbolScanImage::query()->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status')->all(),
            'flaggedFiles' => DB::table('files')->where('has_historical_symbols', true)->count(),
            'open' => $open,
        ];
    }
}
