<?php

namespace App\Filament\Resources;

use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\DateTimePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\Filter;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\BulkAction;
use App\Filament\Resources\TestserverSessionResource\Pages\ListTestserverSessions;
use App\Filament\Resources\TestserverSessionResource\Pages\ViewTestserverSession;
use App\Filament\Resources\TestserverSessionResource\Pages\EditTestserverSession;
use App\Filament\Resources\TestserverSessionResource\Pages;
use App\Jobs\ExpireTestSessionJob;
use App\Models\TestserverSession;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TestserverSessionResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    protected static ?string $model = TestserverSession::class;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-clock';
    protected static string | \UnitEnum | null $navigationGroup = 'Server Hosting';
    protected static ?string $navigationLabel = 'Test Sessions';
    protected static ?int $navigationSort = 11;

    /** Sessions können nicht manuell erstellt werden */
    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        // Edit-Form (alles read-only, nur zum Anschauen)
        return $schema->components([
            Section::make(__('Session Info'))
                ->columns(3)
                ->schema([
                    TextInput::make('id')->disabled(),
                    TextInput::make('session_token')->disabled()->columnSpan(2),
                    Select::make('testserver_id')
                        ->relationship('testserver', 'name')
                        ->disabled(),
                    TextInput::make('status')->disabled(),
                    TextInput::make('mod_name')->disabled(),
                ]),

            Section::make(__('Map & Connect'))
                ->columns(2)
                ->schema([
                    TextInput::make('map_slug')->disabled(),
                    TextInput::make('map_pk3_filename')->disabled(),
                    TextInput::make('connect_address')->disabled(),
                    TextInput::make('connect_password')->disabled(),
                ]),

            Section::make(__('User & Tracking'))
                ->columns(2)
                ->schema([
                    TextInput::make('ip_address')->disabled(),
                    TextInput::make('country_code')->disabled(),
                    Select::make('user_id')
                        ->relationship('user', 'name')
                        ->disabled()
                        ->placeholder(__('Anonym')),
                    Textarea::make('user_agent')
                        ->disabled()
                        ->columnSpanFull()
                        ->rows(2),
                ]),

            Section::make(__('Timing'))
                ->columns(2)
                ->schema([
                    DateTimePicker::make('reserved_at')->disabled(),
                    DateTimePicker::make('started_at')->disabled(),
                    DateTimePicker::make('expires_at')->disabled(),
                    DateTimePicker::make('ended_at')->disabled(),
                ]),

            Section::make(__('Stats'))
                ->columns(3)
                ->schema([
                    TextInput::make('peak_players')->disabled()->numeric(),
                    TextInput::make('total_player_minutes')->disabled()->numeric(),
                    TextInput::make('snapshot_count')->disabled()->numeric(),
                    Textarea::make('error_message')
                        ->disabled()
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('#')
                    ->sortable(),

                TextColumn::make('testserver.name')
                    ->label(__('Server'))
                    ->sortable()
                    ->badge()
                    ->color('gray'),

                TextColumn::make('status')
                    ->badge()
                    ->colors([
                        'gray'    => ['pending', 'launching'],
                        'success' => 'active',
                        'warning' => 'expiring',
                        'info'    => 'expired',
                        'danger'  => ['failed', 'cancelled'],
                    ])
                    ->icon(fn (string $state) => match ($state) {
                        'pending'   => 'heroicon-o-clock',
                        'launching' => 'heroicon-o-arrow-path',
                        'active'    => 'heroicon-o-play-circle',
                        'expiring'  => 'heroicon-o-pause-circle',
                        'expired'   => 'heroicon-o-check-circle',
                        'cancelled' => 'heroicon-o-x-circle',
                        'failed'    => 'heroicon-o-exclamation-triangle',
                        default     => null,
                    }),

                TextColumn::make('map_slug')
                    ->label(__('Map'))
                    ->searchable()
                    ->limit(20),

                TextColumn::make('mod_name')
                    ->label(__('Mod'))
                    ->badge()
                    ->color('info'),

                TextColumn::make('ip_address')
                    ->label(__('IP'))
                    ->searchable()
                    ->fontFamily('mono')
                    ->size('sm')
                    ->copyable(),

                TextColumn::make('country_code')
                    ->label(__('Land'))
                    ->placeholder('?')
                    ->badge(),

                TextColumn::make('user.name')
                    ->label(__('User'))
                    ->placeholder(__('Anonym'))
                    ->toggleable(),

                TextColumn::make('started_at')
                    ->label(__('Gestartet'))
                    ->dateTime('H:i')
                    ->sortable()
                    ->since()
                    ->placeholder('—'),

                TextColumn::make('expires_at')
                    ->label(__('Verbleibt'))
                    ->state(function (TestserverSession $record): string {
                        if (!in_array($record->status, ['pending','launching','active'])) {
                            return '—';
                        }
                        $sec = $record->remaining_seconds;
                        if ($sec <= 0) return 'abgelaufen';
                        $min = (int) floor($sec / 60);
                        return "{$min}m " . ($sec % 60) . "s";
                    })
                    ->badge()
                    ->color(fn (TestserverSession $record) =>
                        $record->isActive() ? 'success' : 'gray'
                    ),

                TextColumn::make('peak_players')
                    ->label(__('Peak'))
                    ->numeric()
                    ->alignEnd()
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->label(__('Erstellt'))
                    ->dateTime('d.m. H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->multiple()
                    ->options([
                        'pending'   => __('⏳ Pending'),
                        'launching' => __('🔄 Launching'),
                        'active'    => __('✅ Active'),
                        'expiring'  => __('⏸ Expiring'),
                        'expired'   => __('✓ Expired'),
                        'cancelled' => __('❌ Cancelled'),
                        'failed'    => __('⚠ Failed'),
                    ]),

                Filter::make('aktive_sessions')
                    ->label(__('Nur aktive Sessions'))
                    ->query(fn (Builder $q) => $q->whereIn('status', ['pending','launching','active'])),

                Filter::make('heute')
                    ->label(__('Heute'))
                    ->query(fn (Builder $q) => $q->whereDate('created_at', today())),

                Filter::make('diese_woche')
                    ->label(__('Diese Woche'))
                    ->query(fn (Builder $q) => $q->where('created_at', '>=', now()->startOfWeek())),

                SelectFilter::make('testserver')
                    ->relationship('testserver', 'name'),

                SelectFilter::make('mod_name')
                    ->options(fn () => TestserverSession::query()
                        ->distinct()
                        ->pluck('mod_name', 'mod_name')
                        ->toArray()
                    ),
            ])
            ->recordActions([
                Action::make('forceStop')
                    ->label(__('Stop'))
                    ->icon('heroicon-o-stop-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(__('Session beenden?'))
                    ->visible(fn (TestserverSession $r) =>
                        in_array($r->status, ['pending','launching','active']))
                    ->action(function (TestserverSession $record) {
                        ExpireTestSessionJob::dispatch($record->id, 'forced');
                        Notification::make()
                            ->title(__('Session wird beendet'))
                            ->body("Session #{$record->id} wird via Worker gestoppt")
                            ->success()
                            ->send();
                    }),

                ViewAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('forceStopBulk')
                        ->label(__('Alle ausgewählten stoppen'))
                        ->icon('heroicon-o-stop-circle')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->action(function ($records) {
                            $count = 0;
                            foreach ($records as $record) {
                                if (in_array($record->status, ['pending','launching','active'])) {
                                    ExpireTestSessionJob::dispatch($record->id, 'forced');
                                    $count++;
                                }
                            }
                            Notification::make()
                                ->title("{$count} Sessions werden gestoppt")
                                ->success()
                                ->send();
                        }),
                ]),
            ])
            ->poll('10s'); // Live-Refresh
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTestserverSessions::route('/'),
            'view'  => ViewTestserverSession::route('/{record}'),
            'edit'  => EditTestserverSession::route('/{record}/edit'),
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        $active = static::getModel()::active()->count();
        return $active > 0 ? (string) $active : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'success';
    }
}
