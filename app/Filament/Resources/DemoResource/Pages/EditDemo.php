<?php

namespace App\Filament\Resources\DemoResource\Pages;

use Filament\Actions\DeleteAction;
use App\Filament\Resources\DemoResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditDemo extends EditRecord
{
    use \App\Filament\Concerns\KeepsScanResult;

    protected static string $resource = DemoResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
