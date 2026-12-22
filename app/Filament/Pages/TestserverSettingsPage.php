<?php

namespace App\Filament\Pages;

use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use App\Models\TestserverSetting;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;

class TestserverSettingsPage extends Page implements HasForms
{
    use \App\Filament\Concerns\TranslatesPageLabels;

    use HasPageShield;

    use InteractsWithForms;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-cog-6-tooth';
    protected string $view = 'filament.pages.testserver-settings-page';
    protected static string | \UnitEnum | null $navigationGroup = 'Server Hosting';
    protected static ?string $navigationLabel = 'Testserver Settings';
    protected static ?int $navigationSort = 12;
    protected static ?string $title = 'Testserver Settings';

    public ?array $data = [];

    public function mount(): void
    {
        $settings = TestserverSetting::current();
        $this->form->fill($settings->toArray());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('🎮 Feature Toggles'))
                    ->description(__('Hauptschalter für das Testserver-System'))
                    ->columns(3)
                    ->schema([
                        Toggle::make('feature_enabled')
                            ->label(__('System aktiviert'))
                            ->helperText(__('Kill-Switch: wenn aus, ist /testserver/launch komplett deaktiviert.'))
                            ->onColor('success')
                            ->offColor('danger'),
                        Toggle::make('public_visible')
                            ->label(__('Sidebar-Button auf Map-Pages'))
                            ->helperText(__('"Map testen"-Button anzeigen?')),
                        Toggle::make('require_login')
                            ->label(__('Login erforderlich'))
                            ->helperText(__('Nur eingeloggte User dürfen testen (für später).')),
                    ]),

                Section::make(__('☁️ Cloudflare Turnstile (Captcha)'))
                    ->description(__('Schutz vor Bots beim Reservieren. Vorbereitet, default deaktiviert.'))
                    ->columns(1)
                    ->schema([
                        Toggle::make('turnstile_enabled')
                            ->label(__('Turnstile aktivieren'))
                            ->live()
                            ->helperText(__('Bei aktiviert wird vor jedem Reservieren ein unsichtbares Captcha geprüft.')),
                        TextInput::make('turnstile_site_key')
                            ->label(__('Turnstile Site Key'))
                            ->password()
                            ->revealable()
                            ->maxLength(128)
                            ->visible(fn (Get $get) => $get('turnstile_enabled')),
                        TextInput::make('turnstile_secret_key')
                            ->label(__('Turnstile Secret Key'))
                            ->password()
                            ->revealable()
                            ->maxLength(128)
                            ->visible(fn (Get $get) => $get('turnstile_enabled')),
                    ])
                    ->collapsible()
                    ->collapsed(fn ($get) => !$get('turnstile_enabled')),

                Section::make(__('🛡️ Rate Limiting'))
                    ->description(__('Begrenzungen pro IP. Vorbereitet, default deaktiviert (jeder darf unbegrenzt).'))
                    ->columns(1)
                    ->schema([
                        Toggle::make('rate_limit_enabled')
                            ->label(__('Rate-Limiting aktivieren'))
                            ->live()
                            ->helperText(__('Wenn aus: keine Limits, jede IP darf beliebig oft testen.')),

                        Section::make(__('Anonyme Nutzer (nicht eingeloggt)'))
                            ->columns(2)
                            ->schema([
                                TextInput::make('anon_max_per_hour')
                                    ->label(__('Max pro Stunde'))
                                    ->numeric()
                                    ->minValue(1)
                                    ->maxValue(100)
                                    ->required(),
                                TextInput::make('anon_max_per_day')
                                    ->label(__('Max pro Tag'))
                                    ->numeric()
                                    ->minValue(1)
                                    ->maxValue(500)
                                    ->required(),
                            ])
                            ->visible(fn ($get) => $get('rate_limit_enabled'))
                            ->compact(),

                        Section::make(__('Eingeloggte Nutzer'))
                            ->columns(2)
                            ->schema([
                                TextInput::make('user_max_per_hour')
                                    ->label(__('Max pro Stunde'))
                                    ->numeric()
                                    ->minValue(1)
                                    ->maxValue(100)
                                    ->required(),
                                TextInput::make('user_max_per_day')
                                    ->label(__('Max pro Tag'))
                                    ->numeric()
                                    ->minValue(1)
                                    ->maxValue(500)
                                    ->required(),
                            ])
                            ->visible(fn ($get) => $get('rate_limit_enabled'))
                            ->compact(),

                        TextInput::make('cooldown_minutes')
                            ->label(__('Cooldown zwischen Sessions'))
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(120)
                            ->suffix('Minuten')
                            ->required()
                            ->visible(fn ($get) => $get('rate_limit_enabled')),
                    ])
                    ->collapsible()
                    ->collapsed(fn ($get) => !$get('rate_limit_enabled')),

                Section::make(__('⏱️ Session-Dauer'))
                    ->columns(1)
                    ->schema([
                        TextInput::make('default_session_minutes')
                            ->label(__('Standard Session-Dauer'))
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(120)
                            ->suffix('Minuten')
                            ->required()
                            ->helperText(__('Wird pro Server überschrieben durch das `max_session_minutes` Feld in Testservers.')),
                    ]),

                Section::make(__('📝 Public-Texte'))
                    ->description(__('Texte auf der /testserver/launch Seite'))
                    ->columns(1)
                    ->schema([
                        Textarea::make('public_intro_text')
                            ->label(__('Intro-Text (oben auf der Page)'))
                            ->rows(3)
                            ->maxLength(500),
                        Textarea::make('public_rules_text')
                            ->label(__('Regeln/Hinweise'))
                            ->rows(3)
                            ->maxLength(500),
                    ])
                    ->collapsible(),
            ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();

        $settings = TestserverSetting::current();
        $settings->update($data);

        Notification::make()
            ->title(__('Einstellungen gespeichert'))
            ->success()
            ->send();
    }

    public function resetToDefaults(): void
    {
        $defaults = [
            'feature_enabled'         => true,
            'public_visible'          => true,
            'require_login'           => false,
            'turnstile_enabled'       => false,
            'rate_limit_enabled'      => false,
            'anon_max_per_hour'       => 2,
            'anon_max_per_day'        => 6,
            'user_max_per_hour'       => 3,
            'user_max_per_day'        => 10,
            'cooldown_minutes'        => 5,
            'default_session_minutes' => 20,
        ];

        $settings = TestserverSetting::current();
        $settings->update($defaults);
        $this->form->fill($settings->fresh()->toArray());

        Notification::make()
            ->title(__('Auf Standardwerte zurückgesetzt'))
            ->success()
            ->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')
                ->label(__('Speichern'))
                ->color('primary')
                ->icon('heroicon-o-check')
                ->action('save'),
            Action::make('reset')
                ->label(__('Defaults wiederherstellen'))
                ->color('gray')
                ->icon('heroicon-o-arrow-uturn-left')
                ->requiresConfirmation()
                ->modalHeading(__('Wirklich alle Einstellungen auf Defaults zurücksetzen?'))
                ->action('resetToDefaults'),
        ];
    }
}
