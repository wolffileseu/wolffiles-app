<?php

namespace App\Filament\Resources\SeasonalEventResource\Pages;

use App\Filament\Resources\SeasonalEventResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Cache;

class CreateSeasonalEvent extends CreateRecord
{
    protected static string $resource = SeasonalEventResource::class;

    protected function afterCreate(): void
    {
        Cache::forget('seasonal_events');
    }
}
