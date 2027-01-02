<?php
namespace App\Filament\Resources\WikiArticleResource\Pages;
use Filament\Actions\DeleteAction;
use App\Filament\Resources\WikiArticleResource;
use App\Models\WikiRevision;
use Filament\Actions;
use Illuminate\Database\Eloquent\Model;
use Filament\Resources\Pages\EditRecord;
class EditWikiArticle extends EditRecord
{
    protected static string $resource = WikiArticleResource::class;
    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    /** change_summary ist kein Feld des Artikels, sondern gehört zur Revision. */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return WikiRevision::as(auth()->id(), ($this->data['change_summary'] ?? null) ?: null, fn () => parent::handleRecordUpdate($record, $data));
    }
}
