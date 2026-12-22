<?php

namespace App\Filament\Resources\WaybackSiteResource\Pages;

use App\Filament\Resources\WaybackSiteResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Cache;

class CreateWaybackSite extends CreateRecord
{
    protected static string $resource = WaybackSiteResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['status'] = 'queued';

        return $data;
    }

    protected function afterCreate(): void
    {
        Cache::forget('wayback:sites');
    }
}
