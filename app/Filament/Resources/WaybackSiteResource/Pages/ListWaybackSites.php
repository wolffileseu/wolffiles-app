<?php

namespace App\Filament\Resources\WaybackSiteResource\Pages;

use App\Filament\Resources\WaybackSiteResource;
use App\Services\Wayback\WaybackUrl;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListWaybackSites extends ListRecords
{
    protected static string $resource = WaybackSiteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('open')->label(__('Open archive'))->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')->url(WaybackUrl::base() . '/', true),
            CreateAction::make(),
        ];
    }
}
