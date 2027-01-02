<?php

namespace App\Filament\Widgets;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Actions\Action;
use App\Filament\Resources\FileResource;
use App\Models\File;
use App\Support\FileReview;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class PendingUploadsWidget extends BaseWidget
{
    protected static ?int $sort = 6;
    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 2];

    public static function canView(): bool
    {
        return FileReview::canReview(auth()->user()) && File::where('status', 'pending')->exists();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('Pending Uploads'))
            ->query(File::query()->where('status', 'pending')->latest())
            ->columns([
                TextColumn::make('title')->limit(40),
                TextColumn::make('category.name'),
                TextColumn::make('user.name')->label(__('Uploader')),
                TextColumn::make('file_size_formatted')->label(__('Size')),
                TextColumn::make('game')->badge(),
                IconColumn::make('virus_clean')->boolean()->label(__('Scan')),
                TextColumn::make('created_at')->since(),
            ])
            // Dieselben Knöpfe wie in der Dateiliste: mit Rechten, fertigen Gründen und Sperre bei Virenfund
            ->recordActions([
                FileResource::checkAction(),
                ...FileResource::reviewActions(),
                Action::make('view')
                    ->label(__('Edit'))
                    ->icon('heroicon-o-pencil-square')
                    ->url(fn (File $record) => FileResource::getUrl('edit', ['record' => $record])),
            ], position: RecordActionsPosition::BeforeColumns)
            ->paginated([5]);
    }
}
