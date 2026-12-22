<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Services\FullArchiveService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class FullArchiveSettings extends Page
{
    use \App\Filament\Concerns\TranslatesPageLabels;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-archive-box-arrow-down';
    protected static string | \UnitEnum | null $navigationGroup = 'Settings';
    protected static ?string $navigationLabel = 'Komplett-Archiv';
    protected static ?string $title = 'Komplett-Archiv (versteckter Download)';
    protected static ?int $navigationSort = 60;

    protected string $view = 'filament.pages.full-archive-settings';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasRole('super_admin');
    }

    protected function getViewData(): array
    {
        $archive = app(FullArchiveService::class);

        return [
            'link' => $archive->link(),
            'state' => $archive->state(),
            'building' => $archive->isBuilding(),
            'requested' => $archive->rebuildRequested(),
            'downloads' => (int) Setting::get(FullArchiveService::DOWNLOADS_KEY, 0),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('rebuild')
                ->label(__('Jetzt neu bauen'))
                ->icon('heroicon-o-arrow-path')
                ->requiresConfirmation()
                ->modalDescription(__('Das Archiv wird in den nächsten 5 Minuten im Hintergrund neu erstellt. Das dauert je nach Größe einige Stunden; der bisherige Download bleibt so lange gültig.'))
                ->action(function () {
                    app(FullArchiveService::class)->requestRebuild();
                    Notification::make()->title(__('Neubau angefordert – startet innerhalb von 5 Minuten.'))->success()->send();
                }),
            Action::make('regenerate')
                ->label(__('Neuen Link erzeugen'))
                ->icon('heroicon-o-key')
                ->color('danger')
                ->requiresConfirmation()
                ->modalDescription(__('Der bisherige Link funktioniert danach nicht mehr. Alle, die ihn haben, brauchen den neuen Link.'))
                ->action(function () {
                    app(FullArchiveService::class)->regenerateToken();
                    Notification::make()->title(__('Neuer Link erzeugt – der alte ist ungültig.'))->success()->send();
                }),
        ];
    }
}
