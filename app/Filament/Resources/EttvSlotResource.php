<?php

namespace App\Filament\Resources;

use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use App\Filament\Resources\EttvSlotResource\Pages\ListEttvSlots;
use App\Filament\Resources\EttvSlotResource\Pages\EditEttvSlot;
use App\Filament\Resources\EttvSlotResource\Pages;
use App\Models\EttvSlot;
use App\Services\PterodactylService;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Notifications\Notification;

class EttvSlotResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    protected static ?string $model = EttvSlot::class;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-tv';
    protected static string | \UnitEnum | null $navigationGroup = 'ETTV';
    protected static ?string $navigationLabel = 'Server Slots';
    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Slot Info'))->schema([
                TextInput::make('slot_number')->required()->numeric(),
                TextInput::make('port')->required()->numeric(),
                TextInput::make('pterodactyl_uuid')->required()->maxLength(36),
            ])->columns(3),
            Section::make(__('Status'))->schema([
                Select::make('status')->options([
                    'idle' => __('Idle'), 'starting' => __('Starting'), 'playing' => __('Playing'),
                    'relay' => __('Live Relay'), 'reserved' => __('Reserved'), 'error' => __('Error'),
                ]),
                Select::make('mode')->options([
                    'demo' => __('Demo'), 'relay' => __('Relay'), 'showcase' => __('Showcase'),
                ])->nullable(),
                TextInput::make('reservation_reason')->maxLength(255),
            ])->columns(3),
            Section::make(__('Match / Demo'))->schema([
                TextInput::make('demo_name'),
                TextInput::make('map_name'),
                TextInput::make('match_server_ip')->label(__('Relay IP')),
                TextInput::make('match_server_port')->label(__('Relay Port'))->numeric(),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('slot_number')->label(__('Slot'))->sortable()->badge(),
                TextColumn::make('port')->sortable(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state, $record) => $record->getStatusBadge() . ' ' . ucfirst($state))
                    ->color(fn (string $state): string => match ($state) {
                        'idle' => 'gray', 'starting' => 'warning', 'playing' => 'info',
                        'relay' => 'success', 'reserved' => 'warning', 'error' => 'danger', default => 'gray',
                    }),
                TextColumn::make('mode')->badge()->color(fn (?string $state): string => match ($state) {
                    'demo' => 'info', 'relay' => 'success', 'showcase' => 'warning', default => 'gray',
                }),
                TextColumn::make('demo_name')->label(__('Content'))->formatStateUsing(function ($state, $record) {
                    if ($record->mode === 'relay' && $record->match_server_ip) {
                        return $record->match_server_ip . ':' . $record->match_server_port;
                    }
                    return $state ?: '-';
                }),
                TextColumn::make('map_name')->label(__('Map')),
                TextColumn::make('spectator_count')->label(__('Specs'))->alignCenter(),
                TextColumn::make('started_at')->label(__('Runtime'))->since()->placeholder('-'),
                TextColumn::make('user.name')->label(__('Started By'))->placeholder('-'),
            ])
            ->defaultSort('slot_number')
            ->recordActions([
                // ── START RELAY ──
                Action::make('start_relay')
                    ->label(__('Start Relay'))
                    ->icon('heroicon-o-signal')
                    ->color('success')
                    ->visible(fn (EttvSlot $record) => $record->isAvailable() || $record->status === 'reserved')
                    ->schema([
                        TextInput::make('server_ip')
                            ->label(__('Match Server IP'))
                            ->required()
                            ->placeholder('192.168.1.100'),
                        TextInput::make('server_port')
                            ->label(__('Match Server Port'))
                            ->required()
                            ->numeric()
                            ->default(27960),
                        TextInput::make('relay_password')
                            ->label(__('ETTV/Slave Password'))
                            ->placeholder(__('optional')),
                    ])
                    ->action(function (EttvSlot $record, array $data) {
                        $ptero = app(PterodactylService::class);

                        $record->update([
                            'status' => 'starting',
                            'mode' => 'relay',
                            'match_server_ip' => $data['server_ip'],
                            'match_server_port' => (int) $data['server_port'],
                            'user_id' => auth()->id(),
                            'started_at' => now(),
                            'expires_at' => now()->addHours(3),
                        ]);

                        $success = $ptero->startRelay(
                            $record,
                            $data['server_ip'],
                            (int) $data['server_port'],
                            $data['relay_password'] ?? ''
                        );

                        if ($success) {
                            $record->update(['status' => 'relay']);
                            Notification::make()
                                ->title(__("Relay gestartet!"))
                                ->body("Slot {$record->slot_number} verbindet sich mit {$data['server_ip']}:{$data['server_port']}")
                                ->success()->send();
                        } else {
                            $record->update(['status' => 'error']);
                            Notification::make()
                                ->title(__('Relay Start fehlgeschlagen!'))
                                ->danger()->send();
                        }
                    }),

                // ── START DEMO ──
                Action::make('start_demo')
                    ->label(__('Start Demo'))
                    ->icon('heroicon-o-play')
                    ->color('info')
                    ->visible(fn (EttvSlot $record) => $record->isAvailable() || $record->status === 'reserved')
                    ->schema([
                        TextInput::make('demo_name')
                            ->label(__('Demo Filename (ohne .tv_84)'))
                            ->required()
                            ->default('demo0000')
                            ->placeholder(__('demo0000')),
                    ])
                    ->action(function (EttvSlot $record, array $data) {
                        $ptero = app(PterodactylService::class);

                        $record->update([
                            'status' => 'starting',
                            'mode' => 'demo',
                            'demo_name' => $data['demo_name'],
                            'user_id' => auth()->id(),
                            'started_at' => now(),
                            'expires_at' => now()->addMinutes(30),
                        ]);

                        $success = $ptero->startDemo($record, $data['demo_name']);

                        if ($success) {
                            $record->update(['status' => 'playing']);
                            Notification::make()
                                ->title(__("Demo gestartet!"))
                                ->body("Slot {$record->slot_number} spielt {$data['demo_name']}")
                                ->success()->send();
                        } else {
                            $record->update(['status' => 'error']);
                            Notification::make()
                                ->title(__('Demo Start fehlgeschlagen!'))
                                ->danger()->send();
                        }
                    }),

                // ── STOP ──
                Action::make('stop')
                    ->label(__('Stop'))
                    ->icon('heroicon-o-stop')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (EttvSlot $record) => $record->isRunning())
                    ->action(function (EttvSlot $record) {
                        app(PterodactylService::class)->killServer($record);
                        $record->release();
                        Notification::make()->title(__('Server gestoppt'))->success()->send();
                    }),

                // ── RELEASE ──
                Action::make('release')
                    ->label(__('Release'))
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->visible(fn (EttvSlot $record) => $record->status === 'reserved')
                    ->action(function (EttvSlot $record) {
                        $record->release();
                        Notification::make()->title(__('Slot freigegeben'))->success()->send();
                    }),

                EditAction::make(),
            ])
            ->poll('15s');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEttvSlots::route('/'),
            'edit' => EditEttvSlot::route('/{record}/edit'),
        ];
    }
}
