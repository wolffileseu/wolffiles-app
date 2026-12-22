<?php
namespace App\Filament\Resources;

use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Placeholder;
use Illuminate\Support\HtmlString;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\Filter;
use Filament\Actions\EditAction;
use Filament\Actions\Action;
use App\Filament\Resources\TrackerClanResource\Pages\ListTrackerClans;
use App\Filament\Resources\TrackerClanResource\Pages\EditTrackerClan;
use App\Filament\Resources\TrackerClanResource\Pages;
use App\Models\Tracker\TrackerClan;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class TrackerClanResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    protected static ?string $model = TrackerClan::class;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-flag';
    protected static string | \UnitEnum | null $navigationGroup = 'Clans';
    protected static ?string $navigationLabel = 'Tracker Clans (auto)';
    protected static ?int $navigationSort = 3;

    /**
     * Tracker clans are created by the auto-detection service, not by admins.
     * Direct creation is disabled to keep that pipeline clean.
     */
    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([

            Section::make(__('Identity'))->schema([
                TextInput::make('tag')->required()->maxLength(50)
                    ->helperText(__('Display tag as seen in player names (e.g. [RoG], =RoG=).')),
                TextInput::make('tag_clean')->required()->maxLength(50)
                    ->helperText(__('Stripped tag used for matching/searching (e.g. RoG).')),
                TextInput::make('name')->maxLength(255)
                    ->helperText(__('Optional full clan name.')),
            ])->columns(3),

            Section::make(__('Status'))->schema([
                Select::make('status')->options([
                    'active'   => __('Active'),
                    'inactive' => __('Inactive'),
                    'merged'   => __('Merged'),
                ])->required(),
                Toggle::make('is_verified')->label(__('Verified'))->inline(false),
                Toggle::make('is_locked')->label(__('Locked'))->inline(false)
                    ->helperText(__('Locked clans are NOT auto-updated by ClanDetectionService. Set automatically on claim approval.')),
            ])->columns(3),

            Section::make(__('Geo'))->schema([
                TextInput::make('country')->maxLength(100),
                TextInput::make('country_code')->maxLength(2)
                    ->helperText(__('2-letter ISO code, e.g. DE, US, NL.')),
            ])->columns(2),

            Section::make(__('Profile (Detail Page)'))->schema([
                Textarea::make('description')->rows(3)->columnSpanFull(),
                TextInput::make('website')->url(),
                TextInput::make('discord'),
                TextInput::make('clan_email')->email(),
            ])->columns(2),

            Section::make(__('Stats (read-only)'))->schema([
                TextInput::make('member_count')->disabled()->dehydrated(false),
                TextInput::make('active_member_count')->disabled()->dehydrated(false),
                TextInput::make('avg_elo')->disabled()->dehydrated(false),
                TextInput::make('total_play_time_minutes')->disabled()->dehydrated(false)->label(__('Total playtime (min)')),
                TextInput::make('first_seen_at')->disabled()->dehydrated(false),
                TextInput::make('last_seen_at')->disabled()->dehydrated(false),
            ])->columns(3)->collapsible()->collapsed(),

            Section::make(__('Registered Clan Link'))->schema([
                Placeholder::make('registered_clan')
                    ->label('')
                    ->content(function ($record) {
                        if (!$record) return '—';
                        $reg = $record->registeredClan;
                        if (!$reg) return new HtmlString('<span class="text-gray-500">No registered clan linked.</span>');
                        $owner = $reg->managers()->where('role', 'leader')->with('user')->first()?->user?->name ?? 'no owner';
                        $url = \App\Support\AdminUrl::to('clans/' . $reg->id . '/edit');
                        return new HtmlString(
                            '<a href="' . $url . '" class="text-amber-500 hover:underline">' . e($reg->name) . '</a>'
                            . ' <span class="text-gray-400">(slug: ' . e($reg->slug) . ', owner: ' . e($owner) . ')</span>'
                        );
                    }),
            ])->collapsible(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('tag')->badge()->color('primary')->searchable(),
                TextColumn::make('tag_clean')->searchable()->sortable()->label(__('Clean')),
                TextColumn::make('name')->searchable()->limit(30)->placeholder('—'),
                TextColumn::make('country_code')->label(__('CC'))->formatStateUsing(fn ($state) => $state ? strtoupper($state) : '—'),
                TextColumn::make('member_count')->numeric()->sortable()->label(__('Members')),
                TextColumn::make('active_member_count')->numeric()->sortable()->label(__('Active')),
                TextColumn::make('avg_elo')->numeric(0)->sortable()->label(__('ELO')),
                TextColumn::make('last_seen_at')->since()->sortable()->label(__('Last seen')),
                IconColumn::make('is_verified')->boolean()->label(__('Verif.')),
                IconColumn::make('is_locked')->boolean()->label(__('Locked')),
                IconColumn::make('has_registered')
                    ->label(__('Reg.'))
                    ->getStateUsing(fn ($record) => $record->registeredClan()->exists())
                    ->boolean(),
                TextColumn::make('status')->badge()
                    ->color(fn ($state) => match($state) { 'active' => 'success', 'inactive' => 'gray', 'merged' => 'warning', default => 'gray' }),
            ])
            ->filters([
                SelectFilter::make('status')->options([
                    'active' => __('Active'), 'inactive' => __('Inactive'), 'merged' => __('Merged'),
                ]),
                TernaryFilter::make('is_locked')->label(__('Locked')),
                TernaryFilter::make('is_verified')->label(__('Verified')),
                Filter::make('has_registered')
                    ->label(__('Has registered clan'))
                    ->query(fn ($query) => $query->whereHas('registeredClan'))
                    ->toggle(),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('viewPublic')->label(__('View public'))
                    ->icon('heroicon-o-globe-alt')->color('gray')
                    ->url(fn ($record) => route('tracker.clan.show', $record->id), shouldOpenInNewTab: true),
            ])
            ->toolbarActions([])
            ->defaultSort('member_count', 'desc');
    }

    public static function getRelations(): array { return []; }

    public static function getPages(): array
    {
        return [
            'index' => ListTrackerClans::route('/'),
            'edit'  => EditTrackerClan::route('/{record}/edit'),
        ];
    }
}
