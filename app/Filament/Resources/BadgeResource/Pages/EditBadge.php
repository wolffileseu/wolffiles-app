<?php
namespace App\Filament\Resources\BadgeResource\Pages;
use Filament\Actions\DeleteAction;
use App\Filament\Resources\BadgeResource;
use App\Models\Badge;
use Filament\Resources\Pages\EditRecord;
class EditBadge extends EditRecord
{
    protected static string $resource = BadgeResource::class;
    // Löschen nähme das Abzeichen allen weg, die es haben: dann nur abschalten
    protected function getHeaderActions(): array { return [DeleteAction::make()->hidden(fn (Badge $record) => $record->users()->withTrashed()->exists())]; }
}
