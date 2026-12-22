<?php

namespace App\Filament\Resources;

use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\CheckboxList;
use App\Models\TestserverMod;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use App\Filament\Resources\TestserverResource\Pages\ListTestservers;
use App\Filament\Resources\TestserverResource\Pages\CreateTestserver;
use App\Filament\Resources\TestserverResource\Pages\EditTestserver;
use App\Filament\Resources\TestserverResource\Pages;
use App\Jobs\ExpireTestSessionJob;
use App\Models\Testserver;
use App\Services\TestserverService;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TestserverResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    protected static ?string $model = Testserver::class;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-beaker';
    protected static string | \UnitEnum | null $navigationGroup = 'Server Hosting';
    protected static ?string $navigationLabel = 'Testservers';
    protected static ?int $navigationSort = 10;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Identifikation'))
                ->columns(3)
                ->schema([
                    TextInput::make('name')
                        ->required()
                        ->maxLength(64),
                    TextInput::make('slug')
                        ->required()
                        ->maxLength(64)
                        ->unique(ignoreRecord: true),
                    TextInput::make('slot_number')
                        ->numeric()
                        ->required()
                        ->minValue(1)
                        ->unique(ignoreRecord: true),
                ]),

            Section::make(__('Pterodactyl Anbindung'))
                ->columns(3)
                ->schema([
                    TextInput::make('pterodactyl_uuid')
                        ->label(__('Pterodactyl UUID'))
                        ->required()
                        ->maxLength(36)
                        ->helperText(__('UUID aus Pterodactyl Panel')),
                    TextInput::make('pterodactyl_server_id')
                        ->label(__('Pterodactyl Server ID'))
                        ->numeric()
                        ->helperText(__('Die kurze Server-ID (z.B. 23)')),
                    Select::make('pterodactyl_egg_id')
                        ->label(__('Egg'))
                        ->options([
                            17 => __('ET: Legacy (Wolffiles)'),
                            18 => __('ET 2.60b Classic'),
                            19 => __('RtCW Multiplayer'),
                        ])
                        ->default(17)
                        ->required(),
                ]),

            Section::make(__('Connect-Info (für User sichtbar)'))
                ->columns(2)
                ->schema([
                    TextInput::make('connect_ip')
                        ->required()
                        ->maxLength(64)
                        ->placeholder('144.76.234.44'),
                    TextInput::make('connect_port')
                        ->numeric()
                        ->required()
                        ->minValue(1024)
                        ->maxValue(65535),
                ]),

            Section::make(__('Defaults (Idle-State)'))
                ->columns(3)
                ->schema([
                    TextInput::make('default_mod')
                        ->required()
                        ->default('legacy')
                        ->maxLength(32),
                    TextInput::make('default_map')
                        ->required()
                        ->default('oasis')
                        ->maxLength(64),
                    TextInput::make('default_config')
                        ->required()
                        ->default('etl_server.cfg')
                        ->maxLength(64),
                ]),

            Section::make(__('Erlaubte Mods'))
                ->description(__('Welche Mods darf der User auf diesem Server starten? Leer lassen = alle aktivierten Mods.'))
                ->schema([
                    CheckboxList::make('allowed_mod_slugs')
                        ->label(__('Mods'))
                        ->options(fn () => TestserverMod::enabled()
                            ->orderBy('sort_order')
                            ->pluck('display_name', 'slug')
                            ->toArray())
                        ->columns(3)
                        ->helperText(__('Hinweis: Nur Mods die auch zum gewählten Egg passen werden im Public-Dropdown angezeigt.')),
                ])
                ->collapsible()
                ->collapsed(),

            Section::make(__('Limits & Sichtbarkeit'))
                ->columns(2)
                ->schema([
                    TextInput::make('max_session_minutes')
                        ->numeric()
                        ->required()
                        ->minValue(1)
                        ->maxValue(120)
                        ->default(20)
                        ->suffix('Minuten'),
                    TextInput::make('max_players')
                        ->numeric()
                        ->required()
                        ->minValue(2)
                        ->maxValue(64)
                        ->default(16),
                    Toggle::make('enabled')
                        ->label(__('Aktiv (im Pool nutzbar)'))
                        ->default(true),
                    Toggle::make('public_visible')
                        ->label(__('Public sichtbar'))
                        ->default(true)
                        ->helperText(__('Wenn aus: nur Admins sehen ihn')),
                ]),

            Section::make(__('Live-Status (read-only)'))
                ->columns(2)
                ->schema([
                    Select::make('status')
                        ->options([
                            'idle'        => __('🟢 Idle'),
                            'reserving'   => __('🟡 Reserving'),
                            'active'      => __('🔴 Active'),
                            'cleanup'     => __('🟠 Cleanup'),
                            'offline'     => __('⚫ Offline'),
                            'maintenance' => __('🔧 Maintenance'),
                        ])
                        ->required(),
                    DateTimePicker::make('last_session_at')
                        ->disabled(),
                    Textarea::make('last_error')
                        ->columnSpanFull()
                        ->disabled(),
                ])
                ->collapsed(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('slot_number')
                    ->label('#')
                    ->sortable()
                    ->badge(),
                TextColumn::make('name')
                    ->searchable()
                    ->weight('bold'),
                TextColumn::make('status')
                    ->badge()
                    ->colors([
                        'success' => 'idle',
                        'warning' => ['reserving', 'cleanup'],
                        'danger'  => 'active',
                        'gray'    => ['offline', 'maintenance'],
                    ])
                    ->formatStateUsing(fn (string $state, Testserver $record) => $record->status_badge . ' ' . ucfirst($state)),
                TextColumn::make('connect_string')
                    ->label(__('Connect'))
                    ->copyable()
                    ->copyMessage('Connect-String kopiert')
                    ->fontFamily('mono')
                    ->size('sm'),
                TextColumn::make('default_mod')
                    ->label(__('Mod'))
                    ->badge()
                    ->color('info'),
                TextColumn::make('total_sessions')
                    ->label(__('Sessions'))
                    ->sortable()
                    ->numeric()
                    ->alignEnd(),
                TextColumn::make('last_session_at')
                    ->label(__('Letzte Session'))
                    ->since()
                    ->placeholder(__('nie')),
                IconColumn::make('enabled')
                    ->boolean()
                    ->label(__('Aktiv')),
                IconColumn::make('public_visible')
                    ->boolean()
                    ->label(__('Public')),
            ])
            ->defaultSort('slot_number')
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'idle' => __('Idle'),
                        'active' => __('Active'),
                        'offline' => __('Offline'),
                        'maintenance' => __('Maintenance'),
                    ]),
                TernaryFilter::make('enabled'),
            ])
            ->recordActions([
                // CONNECTION TEST
                Action::make('testConnection')
                    ->label(__('Test'))
                    ->icon('heroicon-o-signal')
                    ->color('info')
                    ->action(function (Testserver $record) {
                        $svc = new TestserverService();
                        $res = $svc->getResources($record->pterodactyl_uuid);

                        if (!$res) {
                            Notification::make()
                                ->title(__('Pterodactyl Connection Failed'))
                                ->body(__('Kein Resources-Response. UUID falsch oder API-Key Problem?'))
                                ->danger()
                                ->send();
                            return;
                        }

                        $state = $res['current_state'] ?? '?';
                        $uptime = round(($res['resources']['uptime'] ?? 0) / 1000);
                        $mem = round(($res['resources']['memory_bytes'] ?? 0) / 1024 / 1024);

                        Notification::make()
                            ->title("✅ {$record->name}: {$state}")
                            ->body("Uptime: {$uptime}s · Memory: {$mem}MB")
                            ->success()
                            ->send();
                    }),

                // FORCE STOP
                Action::make('forceStop')
                    ->label(__('Force Stop'))
                    ->icon('heroicon-o-stop-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(__('Aktive Session beenden?'))
                    ->modalDescription(__('Beendet die laufende Session sofort und setzt den Server auf Idle.'))
                    ->visible(fn (Testserver $record) => in_array($record->status, ['reserving', 'active', 'cleanup']))
                    ->action(function (Testserver $record) {
                        $active = $record->sessions()
                            ->whereIn('status', ['pending','launching','active'])
                            ->latest()
                            ->first();

                        if ($active) {
                            ExpireTestSessionJob::dispatch($active->id, 'forced');
                            Notification::make()
                                ->title(__('Force-Stop dispatched'))
                                ->body("Session #{$active->id} wird beendet (mode: forced)")
                                ->success()
                                ->send();
                        } else {
                            // Kein active session - Server direkt auf idle setzen
                            $record->update(['status' => 'idle']);
                            Notification::make()
                                ->title(__('Server auf Idle gesetzt'))
                                ->success()
                                ->send();
                        }
                    }),

                // RESET STATUS (Notfall: stuck in 'reserving' o.ä.)
                Action::make('resetStatus')
                    ->label(__('Reset'))
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading(__('Server-Status zurücksetzen?'))
                    ->modalDescription(__('Setzt den Server hart auf "idle". Nutze das nur wenn ein Status hängt.'))
                    ->action(function (Testserver $record) {
                        $record->update(['status' => 'idle', 'last_error' => 'Manuell reset durch Admin']);
                        Notification::make()->title(__('Status reset auf idle'))->success()->send();
                    }),

                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->poll('15s'); // Auto-Refresh alle 15s damit Status live aktualisiert
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index'  => ListTestservers::route('/'),
            'create' => CreateTestserver::route('/create'),
            'edit'   => EditTestserver::route('/{record}/edit'),
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        $active = static::getModel()::where('status', 'active')->count();
        $total  = static::getModel()::where('enabled', true)->count();
        return $active > 0 ? "{$active}/{$total}" : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger'; // rot wenn was läuft
    }
}
