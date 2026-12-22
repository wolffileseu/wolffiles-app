<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ActivityLogResource;
use App\Models\ActivityLog;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

/** Die letzten Aktionen im System (Activity-Log). */
class RecentActivityWidget extends BaseWidget
{
    protected static ?int $sort = 20;

    protected int | string | array $columnSpan = ['default' => 'full', 'xl' => 2];

    public static function canView(): bool
    {
        return ActivityLogResource::canViewAny();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('Recent activity'))
            ->query(ActivityLog::query()->with('user')->latest())
            ->columns([
                TextColumn::make('created_at')->label(__('When'))->since()->color('gray')->size('sm'),
                TextColumn::make('user.name')->label(__('User'))->placeholder(__('System'))->weight('medium'),
                TextColumn::make('action')->label(__('Action'))->badge()->color('primary'),
                TextColumn::make('subject_type')->label(__('Object'))
                    ->formatStateUsing(fn (?string $state, ActivityLog $record) => $state ? class_basename($state) . ' #' . $record->subject_id : '—')
                    ->color('gray'),
            ])
            ->paginated([8])
            ->defaultPaginationPageOption(8);
    }
}
