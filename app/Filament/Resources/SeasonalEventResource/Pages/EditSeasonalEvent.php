<?php

namespace App\Filament\Resources\SeasonalEventResource\Pages;

use App\Filament\Resources\SeasonalEventResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Cache;

class EditSeasonalEvent extends EditRecord
{
    protected static string $resource = SeasonalEventResource::class;

    protected function afterSave(): void
    {
        Cache::forget('seasonal_events');
    }

    protected function getHeaderActions(): array
    {
        return [\Filament\Actions\DeleteAction::make()->after(fn () => Cache::forget('seasonal_events'))];
    }
}
