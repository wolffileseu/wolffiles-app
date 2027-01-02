<?php

namespace App\Filament\Pages;

use App\Models\SymbolScanImage;
use App\Support\AdminUrl;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Prüfliste für den Bild-Scan nach NS-Kennzeichen. Jede Entscheidung gilt für alle Dateien,
 * die dasselbe Bild enthalten, und setzt/entfernt files.has_historical_symbols.
 *
 * Die Seite ist nur der Rahmen: Gearbeitet wird im Browser (resources/js/symbol-review.js), der seine Daten
 * vom SymbolReviewController holt. Über Livewire war jeder Klick ein Neuaufbau mit allen Vorschaubildern.
 */
class SymbolReview extends Page
{
    use \App\Filament\Concerns\TranslatesPageLabels;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-eye';
    protected static string | \UnitEnum | null $navigationGroup = 'Files';
    protected static ?int $navigationSort = 50;

    protected string $view = 'filament.pages.symbol-review';

    public static function canAccess(): bool
    {
        $u = auth()->user();
        return (bool) ($u?->hasRole('super_admin') || $u?->hasRole('admin'));
    }

    public static function getNavigationLabel(): string | Htmlable
    {
        return __('symbols.nav');
    }

    public function getTitle(): string | Htmlable
    {
        return __('symbols.title');
    }

    public static function getNavigationBadge(): ?string
    {
        $n = SymbolScanImage::where('status', 'pending')->count();
        return $n ? (string) $n : null;
    }

    protected function getViewData(): array
    {
        return ['config' => [
            // Relative Adressen: die Seite läuft auch auf der Admin-Subdomain
            'urls' => collect(['list', 'items', 'files', 'decide'])->mapWithKeys(fn ($name) => [$name => route("symbol-review.{$name}", absolute: false)]),
            'images' => dirname(route('symbol-review.image', ['thumb', 1], false), 2),
            'login' => AdminUrl::to('login'),
            'user' => auth()->id(),
            'name' => auth()->user()?->name,
            'token' => csrf_token(),
            'locale' => app()->getLocale(),
            'text' => trans('symbols.js'),
            'labels' => trans('symbols.labels'),
        ]];
    }
}
