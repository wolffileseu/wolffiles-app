<?php

namespace App\Filament\Resources\WaybackSiteResource\Pages;

use App\Filament\Resources\WaybackSiteResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Cache;

class EditWaybackSite extends EditRecord
{
    protected static string $resource = WaybackSiteResource::class;

    protected function afterSave(): void
    {
        Cache::forget('wayback:sites');
        Cache::forget('wayback:hosts');
    }
}
