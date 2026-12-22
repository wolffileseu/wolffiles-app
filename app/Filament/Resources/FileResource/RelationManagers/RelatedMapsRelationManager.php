<?php

namespace App\Filament\Resources\FileResource\RelationManagers;

use Filament\Schemas\Schema;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Actions\AttachAction;
use Filament\Actions\Action;
use Filament\Actions\DetachAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DetachBulkAction;
use App\Models\File;
use Filament\Forms;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class RelatedMapsRelationManager extends RelationManager
{
    use \App\Filament\Concerns\TranslatesRelationManagerTitle;

    protected static string $relationship = 'relatedMaps';

    protected static ?string $title = 'Maps';

    protected static string | \BackedEnum | null $icon = 'heroicon-o-map';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (int) $ownerRecord->category_id === 12; // only on bot files
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('relation_type')
                ->options([
                    'bot_files' => __('Bot files'),
                    'waypoints' => __('Waypoints'),
                    'goals'     => __('Goals'),
                ])
                ->default('bot_files')->required(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('file_name')
            ->columns([
                TextColumn::make('id')->sortable()->toggleable(),
                TextColumn::make('title')->limit(40)->searchable(),
                TextColumn::make('file_name')->limit(40)->searchable()->copyable(),
                TextColumn::make('map_name_clean')->label(__('Map name'))->badge(),
                TextColumn::make('pivot.confidence')
                    ->label(__('Conf.'))
                    ->numeric(decimalPlaces: 2)
                    ->badge()
                    ->color(fn ($state) => match (true) {
                        (float) $state >= 0.85 => 'success',
                        (float) $state >= 0.70 => 'warning',
                        default                => 'danger',
                    }),
                IconColumn::make('pivot.is_manual')->label(__('Manual'))->boolean(),
                TextColumn::make('download_count')->label(__('DLs'))->numeric()->sortable(),
            ])
            ->filters([
                TernaryFilter::make('manual')
                    ->label(__('Manual only'))
                    ->queries(
                        true: fn (Builder $q) => $q->wherePivot('is_manual', true),
                        false: fn (Builder $q) => $q->wherePivot('is_manual', false),
                        blank: fn (Builder $q) => $q,
                    ),
            ])
            ->headerActions([
                AttachAction::make()
                    ->preloadRecordSelect()
                    ->recordSelectSearchColumns(['title', 'file_name', 'map_name_clean'])
                    ->recordSelectOptionsQuery(fn (Builder $q) => $q->where('category_id', 10))
                    ->form(fn (AttachAction $action): array => [
                        $action->getRecordSelect(),
                        Select::make('relation_type')
                            ->options(['bot_files' => __('Bot files'), 'waypoints' => __('Waypoints'), 'goals' => __('Goals')])
                            ->default('bot_files')->required(),
                    ])
                    ->mutateFormDataUsing(function (array $data): array {
                        $data['confidence'] = 1.000;
                        $data['source']     = 'manual';
                        $data['is_manual']  = true;
                        return $data;
                    }),
            ])
            ->recordActions([
                Action::make('open')
                    ->label(__('Open'))
                    ->icon('heroicon-m-arrow-top-right-on-square')
                    ->url(fn (File $record) => route('filament.admin.resources.files.edit', ['record' => $record->slug]))
                    ->openUrlInNewTab(),
                Action::make('promote')
                    ->label(__('Mark verified'))
                    ->icon('heroicon-m-check-badge')
                    ->color('success')
                    ->visible(fn (File $record) => ! (bool) $record->pivot->is_manual)
                    ->requiresConfirmation()
                    ->action(function (File $record) {
                        $this->getOwnerRecord()->relatedMaps()->updateExistingPivot($record->id, [
                            'is_manual'  => true,
                            'confidence' => 1.000,
                            'source'     => 'manual',
                            'updated_at' => now(),
                        ]);
                    }),
                DetachAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DetachBulkAction::make(),
                ]),
            ])
            ->defaultSort('pivot_confidence', 'desc');
    }
}
