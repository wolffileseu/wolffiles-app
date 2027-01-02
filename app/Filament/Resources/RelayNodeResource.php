<?php

namespace App\Filament\Resources;

use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use App\Filament\Resources\RelayNodeResource\Pages\ListRelayNodes;
use App\Filament\Resources\RelayNodeResource\Pages\CreateRelayNode;
use App\Filament\Resources\RelayNodeResource\Pages\EditRelayNode;
use App\Models\RelayNode;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class RelayNodeResource extends Resource
{
    use \App\Filament\Concerns\AdminOnly;
    use \App\Filament\Concerns\TranslatesResourceLabels;

    protected static ?string $model = RelayNode::class;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-signal';
    protected static string | \UnitEnum | null $navigationGroup = 'Server Hosting';
    protected static ?string $navigationLabel = 'Relay Nodes';
    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Node Info'))
                ->columns(2)
                ->schema([
                    TextInput::make('name')
                        ->required()
                        ->maxLength(100)
                        ->placeholder(__('Relay DE-1 Falkenstein')),
                    TextInput::make('hostname')
                        ->maxLength(255)
                        ->placeholder(__('relay-de1.wolffiles.eu'))
                        ->label(__('Hostname')),
                    Select::make('region')
                        ->options([
                            'eu'    => __('Europe (generic)'),
                            'eu-de' => __('Germany'),
                            'eu-nl' => __('Netherlands'),
                            'eu-pl' => __('Poland'),
                            'eu-fr' => __('France'),
                            'na'    => __('North America'),
                        ])
                        ->default('eu')
                        ->required(),
                    Toggle::make('enabled')
                        ->default(true)
                        ->label(__('Enabled'))
                        ->helperText(__('Disabled nodes are never handed out to clients.')),
                ]),

            Section::make(__('Networking'))
                ->columns(2)
                ->schema([
                    TextInput::make('ws_url')
                        ->required()
                        ->maxLength(255)
                        ->placeholder(__('wss://relay-de1.wolffiles.eu'))
                        ->label(__('WebSocket URL'))
                        ->helperText(__('Public endpoint the browser client connects to.')),
                    TextInput::make('ipv6_prefix')
                        ->maxLength(64)
                        ->placeholder(__('2a01:db8:1234:5678::/64'))
                        ->label(__('IPv6 Prefix'))
                        ->helperText(__('Routed prefix used for per-session source addresses.')),
                    TextInput::make('ipv4_pool')
                        ->maxLength(255)
                        ->placeholder('203.0.113.10, 203.0.113.11')
                        ->label(__('IPv4 Pool'))
                        ->helperText(__('Comma separated. Needed for IPv4-only game servers.'))
                        ->columnSpanFull(),
                    TextInput::make('agent_secret')
                        ->required()
                        ->maxLength(128)
                        ->password()
                        ->revealable()
                        ->default(fn () => Str::random(64))
                        ->label(__('Agent Secret'))
                        ->helperText(__('Shared secret for HMAC ticket validation and heartbeat auth.'))
                        ->columnSpanFull(),
                ]),

            Section::make(__('Capacity'))
                ->columns(2)
                ->schema([
                    TextInput::make('max_sessions')
                        ->numeric()
                        ->default(200)
                        ->minValue(1)
                        ->maxValue(65535)
                        ->required()
                        ->label(__('Max Sessions')),
                    TextInput::make('active_sessions')
                        ->numeric()
                        ->default(0)
                        ->disabled()
                        ->dehydrated(false)
                        ->label(__('Active Sessions'))
                        ->helperText(__('Reported by the agent.')),
                ]),

            Section::make(__('Notes'))
                ->collapsed()
                ->schema([
                    Textarea::make('notes')
                        ->rows(3)
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('region')
                    ->badge()
                    ->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'online'   => 'success',
                        'degraded' => 'warning',
                        'offline'  => 'danger',
                        default    => 'gray',
                    })
                    ->sortable(),
                IconColumn::make('enabled')
                    ->boolean()
                    ->label(__('On')),
                TextColumn::make('active_sessions')
                    ->label(__('Sessions'))
                    ->formatStateUsing(fn ($state, RelayNode $record): string =>
                        $state . ' / ' . $record->max_sessions)
                    ->sortable(),
                TextColumn::make('load_avg')
                    ->label(__('Load'))
                    ->placeholder('-')
                    ->sortable(),
                TextColumn::make('agent_version')
                    ->label(__('Agent'))
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('last_heartbeat_at')
                    ->label(__('Heartbeat'))
                    ->since()
                    ->placeholder(__('never'))
                    ->color(fn (?RelayNode $record): string =>
                        $record && $record->hasFreshHeartbeat() ? 'success' : 'danger')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'online'   => __('Online'),
                        'offline'  => __('Offline'),
                        'degraded' => __('Degraded'),
                        'disabled' => __('Disabled'),
                    ]),
                SelectFilter::make('region')
                    ->options([
                        'eu'    => __('Europe (generic)'),
                        'eu-de' => __('Germany'),
                        'eu-nl' => __('Netherlands'),
                        'eu-pl' => __('Poland'),
                        'eu-fr' => __('France'),
                        'na'    => __('North America'),
                    ]),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->defaultSort('name')
            ->poll('30s');
    }

    public static function getPages(): array
    {
        return [
            'index'  => ListRelayNodes::route('/'),
            'create' => CreateRelayNode::route('/create'),
            'edit'   => EditRelayNode::route('/{record}/edit'),
        ];
    }
}
