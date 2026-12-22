<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SeasonalEventResource\Pages\CreateSeasonalEvent;
use App\Filament\Resources\SeasonalEventResource\Pages\EditSeasonalEvent;
use App\Filament\Resources\SeasonalEventResource\Pages\ListSeasonalEvents;
use App\Models\SeasonalEvent;
use App\Support\Seasons;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SeasonalEventResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    protected static ?string $model = SeasonalEvent::class;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-cake';
    protected static string | \UnitEnum | null $navigationGroup = 'Settings';
    protected static ?string $navigationLabel = 'Own occasions';
    protected static ?string $modelLabel = 'occasion';
    protected static ?string $pluralModelLabel = 'occasions';
    protected static ?int $navigationSort = 63;

    public const LOCALES = ['de' => 'Deutsch', 'en' => 'English', 'fr' => 'Français', 'nl' => 'Nederlands', 'pl' => 'Polski', 'tr' => 'Türkçe'];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasAnyRole(['super_admin', 'admin']);
    }

    public static function form(Schema $schema): Schema
    {
        $tabs = [];
        foreach (self::LOCALES as $code => $label) {
            $tabs[] = Tab::make($label)->schema([
                TextInput::make("messages.$code")->label(__('Greeting'))->maxLength(200)
                    ->placeholder($code === 'de' ? 'z. B. Frohe Ostern! 🐣' : ($code === 'en' ? 'e.g. Happy Easter! 🐣' : '')),
            ]);
        }

        return $schema->components([
            Section::make(__('Occasion'))->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(120)->placeholder(__('e.g. Wolffiles birthday, LAN party, Valentine\'s Day'))->columnSpanFull(),
                DatePicker::make('starts_on')->label(__('From'))->required()->native(false)->displayFormat('d.m.Y'),
                DatePicker::make('ends_on')->label(__('Until'))->required()->native(false)->displayFormat('d.m.Y')->afterOrEqual(fn ($get) => $get('yearly') ? null : 'starts_on'),
                Toggle::make('yearly')->label(__('Repeat every year'))->default(true)
                    ->helperText(__('Only day and month count. Periods across New Year (e.g. 20.12. – 05.01.) work too.')),
                Toggle::make('is_active')->label(__('Active'))->default(true),
            ]),
            Section::make(__('Look'))->columns(2)->schema([
                ToggleButtons::make('effect')->label(__('Effect'))->required()->default('confetti')->inline()->columnSpanFull()
                    ->options(collect(Seasons::EFFECTS)->map(fn ($l) => __($l))->all()),
                ToggleButtons::make('intensity')->label(__('Intensity'))->default(2)->inline()
                    ->options([1 => __('Light'), 2 => __('Normal'), 3 => __('Strong')]),
                Select::make('logo')->label(__('Logo decoration'))->placeholder(__('None'))
                    ->options(collect(Seasons::LOGOS)->map(fn ($l) => __($l))->all()),
            ]),
            Section::make(__('Greeting'))->description(__('Shown once per day at the top of the page, in the visitor\'s language (falls back to English, then German).'))
                ->schema([
                    Tabs::make('messages_tabs')->tabs($tabs),
                    TextInput::make('link_url')->label(__('Link when clicking the greeting'))->url()->maxLength(255)->placeholder('https://wolffiles.eu/…'),
                ]),
            Section::make(__('Display'))->columns(2)->schema([
                Select::make('audience')->label(__('Who sees it'))->default('all')->required()
                    ->options(['all' => __('Everyone'), 'members' => __('Logged-in members only'), 'guests' => __('Guests only')]),
                TextInput::make('priority')->label(__('Priority'))->numeric()->default(0)
                    ->helperText(__('If several occasions overlap, the highest priority wins. Own occasions always take precedence over the built-in ones.')),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->weight('bold')
                    ->description(fn (SeasonalEvent $r) => $r->message()),
                TextColumn::make('period')->label(__('Period'))->state(function (SeasonalEvent $r) {
                    $f = $r->yearly ? 'd.m.' : 'd.m.Y';

                    return $r->starts_on->format($f) . ' – ' . $r->ends_on->format($f) . ($r->yearly ? ' ↻' : '');
                }),
                TextColumn::make('next')->label(__('Next'))->state(function (SeasonalEvent $r) {
                    if ($r->isActiveOn(now())) {
                        return __('Active now');
                    }
                    $w = $r->nextWindow();

                    return $w ? $w[0]->format('d.m.Y') : __('Over');
                })->badge()->color(fn ($state) => $state === __('Active now') ? 'success' : ($state === __('Over') ? 'gray' : 'info')),
                TextColumn::make('effect')->label(__('Effect'))->formatStateUsing(fn ($state) => __(Seasons::EFFECTS[$state] ?? $state)),
                TextColumn::make('logo')->label(__('Logo'))->formatStateUsing(fn ($state) => $state ? __(Seasons::LOGOS[$state] ?? $state) : '–'),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
            ])
            ->defaultSort('starts_on')
            ->recordActions([
                Action::make('preview')->label(__('Preview'))->icon('heroicon-o-eye')->color('gray')
                    ->url(fn (SeasonalEvent $r) => rtrim((string) config('app.url'), '/') . '/?season=custom-' . $r->id, true),
                ReplicateAction::make()->label(__('Duplicate')),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSeasonalEvents::route('/'),
            'create' => CreateSeasonalEvent::route('/create'),
            'edit' => EditSeasonalEvent::route('/{record}/edit'),
        ];
    }
}
