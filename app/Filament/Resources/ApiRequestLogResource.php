<?php

namespace App\Filament\Resources;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use App\Filament\Resources\ApiRequestLogResource\Pages\ListApiRequestLogs;
use App\Filament\Resources\ApiRequestLogResource\Pages;
use App\Models\ApiRequestLog;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ApiRequestLogResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    protected static ?string $model = ApiRequestLog::class;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-signal';
    protected static ?string $navigationLabel = 'API Logs';
    protected static string | \UnitEnum | null $navigationGroup = 'Analytics';
    protected static ?int $navigationSort = 20;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('Time'))
                    ->dateTime('d.m.Y H:i:s')
                    ->sortable(),
                TextColumn::make('method')
                    ->label(__('Method'))
                    ->badge()
                    ->color(fn (string $state): string => match($state) {
                        'GET' => 'success',
                        'POST' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('endpoint')
                    ->label(__('Endpoint'))
                    ->searchable()
                    ->copyable(),
                TextColumn::make('query_string')
                    ->label(__('Query'))
                    ->limit(40),
                TextColumn::make('client_type')
                    ->label(__('Client'))
                    ->badge()
                    ->color(fn (?string $state): string => match($state) {
                        'discord_bot'  => 'primary',
                        'telegram_bot' => 'success',
                        'curl'         => 'warning',
                        'python'       => 'info',
                        'browser'      => 'gray',
                        default        => 'gray',
                    }),
                TextColumn::make('status_code')
                    ->label(__('Status'))
                    ->badge()
                    ->color(fn (int $state): string => match(true) {
                        $state >= 200 && $state < 300 => 'success',
                        $state >= 400 => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('response_ms')
                    ->label(__('ms'))
                    ->suffix(' ms')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('client_type')
                    ->options([
                        'discord_bot'  => __('Discord Bot'),
                        'telegram_bot' => __('Telegram Bot'),
                        'curl'         => __('cURL'),
                        'python'       => __('Python'),
                        'browser'      => __('Browser'),
                        'unknown'      => __('Unknown'),
                        'other'        => __('Other'),
                    ]),
            ])
            ->defaultSort('created_at', 'desc')
            ->paginated([25, 50, 100])
            // Ohne Gesamtzählung (COUNT(*) über die ganze Tabelle kostete ~0,5 s pro Aufruf)
            ->paginationMode(\Filament\Tables\Enums\PaginationMode::Simple);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListApiRequestLogs::route('/'),
        ];
    }

    public static function canCreate(): bool { return false; }
    public static function canEdit(Model $record): bool { return false; }
    public static function canDelete(Model $record): bool { return false; }
}
