<?php

namespace App\Filament\Resources\SeasonalEventResource\Pages;

use App\Filament\Resources\SeasonalEventResource;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Cache;

class ListSeasonalEvents extends ListRecords
{
    protected static string $resource = SeasonalEventResource::class;

    protected function getHeaderActions(): array
    {
        return [\Filament\Actions\CreateAction::make()];
    }
}
