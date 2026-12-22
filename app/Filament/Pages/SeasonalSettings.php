<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Support\Seasons;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

/**
 * @property \Filament\Schemas\Schema $form
 */
class SeasonalSettings extends Page
{
    use \App\Filament\Concerns\TranslatesPageLabels;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-sparkles';
    protected static string | \UnitEnum | null $navigationGroup = 'Settings';
    protected static ?string $navigationLabel = 'Seasonal effects';
    protected static ?string $title = 'Seasonal effects';
    protected static ?int $navigationSort = 62;
    protected string $view = 'filament.pages.seasonal-settings';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasAnyRole(['super_admin', 'admin']);
    }

    public function mount(): void
    {
        $fill = ['seasons_enabled' => (bool) Setting::get('seasons_enabled', true), 'seasonal_logo' => (bool) Setting::get('seasonal_logo', true), 'season_member_birthday' => (bool) Setting::get('season_member_birthday', true)];
        foreach (array_keys(Seasons::SEASONS) as $k) {
            $fill['season_' . $k] = (bool) Setting::get('season_' . $k, true);
        }
        $this->form->fill($fill);
    }

    public function form(Schema $schema): Schema
    {
        $year = now()->year;
        $toggles = [];
        foreach (Seasons::SEASONS as $k => [$effect, $label]) {
            [$from, $to] = Seasons::window($k, $year);
            if ($to->isPast()) {
                [$from, $to] = Seasons::window($k, $year + 1);
            }
            $preview = rtrim((string) config('app.url'), '/') . '/?season=' . $k;
            $toggles[] = Toggle::make('season_' . $k)
                ->label(__($label))
                ->helperText(new HtmlString(e(__('Next: :from – :to', ['from' => $from->format('d.m.Y'), 'to' => $to->format('d.m.Y')]))
                    . ' · <a href="' . e($preview) . '" target="_blank" class="text-primary-500 underline">' . e(__('Preview')) . '</a>'));
        }

        return $schema->components([
            Section::make(__('Seasonal effects'))
                ->description(__('Effects switch on and off automatically by date. Visitors can turn them off with a button; they are hidden for users who prefer reduced motion.'))
                ->schema([
                    Toggle::make('seasons_enabled')->label(__('Enable seasonal effects'))->live(),
                    Toggle::make('season_member_birthday')->label(__('Member birthdays: confetti & greeting for the member, 🎂 next to their name')),
                    Toggle::make('seasonal_logo')->label(__('Decorate the logo (Santa hat, bunny ears, witch hat, party hat)')),
                    Placeholder::make('now')->label(__('Active right now'))
                        ->content(function () {
                            $a = Seasons::active();
                            if (! $a) {
                                return __('None');
                            }
                            if (isset(Seasons::SEASONS[$a['key']])) {
                                return __(Seasons::SEASONS[$a['key']][1]);
                            }
                            if (preg_match('/^custom-(\d+)/', $a['key'], $m)) {
                                return \App\Models\SeasonalEvent::find($m[1])?->name ?? __('None');
                            }

                            return $a['key'] === 'member_birthday' ? __('Member birthdays: confetti & greeting for the member, 🎂 next to their name') : $a['key'];
                        }),
                ]),
            Section::make(__('Occasions'))->columns(2)->schema($toggles),
        ])->statePath('data');
    }

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\Action::make('own')->label(__('Own occasions'))->icon('heroicon-o-cake')
                ->url(\App\Filament\Resources\SeasonalEventResource::getUrl('index')),
            \Filament\Actions\Action::make('new')->label(__('New occasion'))->icon('heroicon-o-plus')->color('gray')
                ->url(\App\Filament\Resources\SeasonalEventResource::getUrl('create')),
        ];
    }

    public function save(): void
    {
        $data = $this->form->getState();
        foreach ($data as $k => $v) {
            Setting::set($k, $v ? '1' : '', 'boolean', 'seasonal');
        }
        Notification::make()->title(__('Saved'))->success()->send();
    }
}
