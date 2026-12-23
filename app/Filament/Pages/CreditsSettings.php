<?php

namespace App\Filament\Pages;

use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use App\Support\Localized;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TagsInput;
use App\Models\Setting;
use Filament\Forms;
use Filament\Pages\Page;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/**
 * @property \Filament\Schemas\Schema $form
 */
class CreditsSettings extends Page
{
    use \App\Filament\Concerns\TranslatesPageLabels;

    use HasPageShield;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-heart';
    protected static string | \UnitEnum | null $navigationGroup = 'Settings';
    protected static ?string $navigationLabel = 'Credits';
    protected static ?string $title = 'Credits verwalten';
    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.pages.credits-settings';

    public ?array $data = [];


    public function mount(): void
    {
        $credits = Setting::get('credits_entries', []);
        $hall = Setting::get('credits_hall_of_fame', []);
        $header = Localized::normalize(Setting::get('credits_header_text', 'Wolffiles.eu wird möglich gemacht durch diese großartigen Menschen und Projekte.'));
        $footer = Localized::normalize(Setting::get('credits_footer_text', 'Vielen Dank an alle, die Wolffiles.eu unterstützen! ❤️'));
        // Standardtexte gleich mit Übersetzungen vorbelegen
        if (($header['de'] ?? '') === 'Wolffiles.eu wird möglich gemacht durch diese großartigen Menschen und Projekte.') {
            $header += [
                'en' => 'Wolffiles.eu is made possible by these great people and projects.',
                'fr' => 'Wolffiles.eu existe grâce à ces personnes et projets formidables.',
                'nl' => 'Wolffiles.eu wordt mogelijk gemaakt door deze geweldige mensen en projecten.',
                'pl' => 'Wolffiles.eu istnieje dzięki tym wspaniałym ludziom i projektom.',
                'tr' => 'Wolffiles.eu bu harika insanlar ve projeler sayesinde var.',
            ];
        }
        if (($footer['de'] ?? '') === 'Vielen Dank an alle, die Wolffiles.eu unterstützen! ❤️') {
            $footer += [
                'en' => 'Thank you to everyone who supports Wolffiles.eu! ❤️',
                'fr' => 'Merci à tous ceux qui soutiennent Wolffiles.eu ! ❤️',
                'nl' => 'Bedankt aan iedereen die Wolffiles.eu steunt! ❤️',
                'pl' => 'Dziękujemy wszystkim, którzy wspierają Wolffiles.eu! ❤️',
                'tr' => 'Wolffiles.eu\'yu destekleyen herkese teşekkürler! ❤️',
            ];
        }
        $norm = fn ($rows, $fields) => collect(is_array($rows) ? $rows : [])->map(function ($r) use ($fields) {
            foreach ($fields as $f) {
                $r[$f] = Localized::normalize($r[$f] ?? '');
            }

            return $r;
        })->all();

        $this->form->fill([
            'header_text' => $header,
            'footer_text' => $footer,
            'is_active' => Setting::get('credits_page_active', true),
            'entries' => $norm($credits, ['role', 'description']),
            'hall_of_fame' => $norm($hall, ['subtitle', 'text']),
            'hall_intro' => Localized::normalize(Setting::get('credits_hall_intro', '')),
        ]);
    }

    /** Reiter je Sprache; $fields = [Feld => fn(string $code) => Komponente] */
    private static function langTabs(string $id, array $fields): Tabs
    {
        $tabs = [];
        foreach (Localized::LOCALES as $code => $label) {
            $tabs[] = Tab::make($label)->schema(array_map(fn ($make) => $make($code), array_values($fields)));
        }

        return Tabs::make($id)->tabs($tabs)->columnSpanFull();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Credits Seite'))
                    ->schema([
                        Toggle::make('is_active')
                            ->label(__('Credits Seite aktiv'))
                            ->default(true),
                        self::langTabs('page_texts', [
                            'header' => fn ($c) => Textarea::make("header_text.$c")->label(__('Einleitungstext'))->rows(3),
                            'footer' => fn ($c) => Textarea::make("footer_text.$c")->label(__('Abschlusstext'))->rows(2),
                        ]),
                    ]),

                Section::make(__('Hall of Fame'))
                    ->description(__('Gedenktafel für Mods, Maps und Menschen, die ET und RtCW geprägt haben. Erscheint oben auf der Credits-Seite.'))
                    ->collapsible()
                    ->schema([
                        self::langTabs('hall_intro_tabs', [
                            'intro' => fn ($c) => Textarea::make("hall_intro.$c")->label(__('Einleitung (optional)'))->rows(2)
                                ->placeholder($c === 'de' ? __('Ohne sie gäbe es die Szene nicht, wie wir sie kennen.') : ''),
                        ]),
                        Repeater::make('hall_of_fame')
                            ->label('')
                            ->schema([
                                TextInput::make('title')
                                    ->label(__('Titel'))
                                    ->required()
                                    ->maxLength(120)
                                    ->placeholder('Days of The Golden Eagle Fall')
                                    ->columnSpan(1),
                                Select::make('game')
                                    ->label(__('Spiel'))
                                    ->options([
                                        'et' => 'Enemy Territory',
                                        'rtcw' => 'Return to Castle Wolfenstein',
                                        'both' => 'ET & RtCW',
                                        'other' => __('Sonstiges'),
                                    ])
                                    ->default('et')
                                    ->required()
                                    ->columnSpan(1),
                                TextInput::make('years')
                                    ->label(__('Jahre (optional)'))
                                    ->maxLength(30)
                                    ->placeholder('2005–2008')
                                    ->columnSpan(1),
                                TagsInput::make('people')
                                    ->label(__('Personen'))
                                    ->placeholder(__('Name eingeben und Enter drücken'))
                                    ->helperText(__('z. B. Miguel, SGCarlo, Robert'))
                                    ->columnSpanFull(),
                                FileUpload::make('logo')
                                    ->label(__('Logo'))
                                    ->disk('s3')
                                    ->directory('partners/hall-of-fame')->visibility('public')
                                    ->image()
                                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/gif', 'image/webp'])
                                    ->maxSize(2048)
                                    ->imagePreviewHeight('80')
                                    ->helperText(__('Max. 2 MB. JPG, PNG, GIF oder WebP.'))
                                    ->columnSpan(1),
                                TextInput::make('logo_url')
                                    ->label(__('…oder Logo-Adresse'))
                                    ->maxLength(500)
                                    ->placeholder('https://…/logo.png')
                                    ->helperText(__('Wird nur genutzt, wenn kein Logo hochgeladen ist.'))
                                    ->columnSpan(1),
                                self::langTabs('hall_texts', [
                                    'subtitle' => fn ($c) => TextInput::make("subtitle.$c")->label(__('Untertitel'))->maxLength(150)
                                        ->placeholder($c === 'en' ? 'A mod for Wolfenstein Enemy Territory' : ''),
                                    'text' => fn ($c) => Textarea::make("text.$c")->label(__('Würdigung'))->rows(3)->maxLength(1000),
                                ]),
                                TextInput::make('url')
                                    ->label(__('Link (optional)'))
                                    ->maxLength(500)
                                    ->placeholder(__('Wolffiles-Datei, Wayback-Archiv oder Webseite'))
                                    ->columnSpan(1),
                                Toggle::make('in_memoriam')
                                    ->label(__('In Gedenken (verstorben)'))
                                    ->helperText(__('Zeigt eine Kerze und „In Gedenken“ auf der Tafel.'))
                                    ->default(false)
                                    ->columnSpan(1),
                            ])
                            ->columns(2)
                            ->collapsible()
                            ->collapsed()
                            ->itemLabel(fn (array $state): ?string => trim(($state['title'] ?? '') . (! empty($state['people']) ? ' — ' . implode(', ', (array) $state['people']) : '')) ?: null)
                            ->addActionLabel(__('Eintrag zur Hall of Fame hinzufügen'))
                            ->reorderable()
                            ->defaultItems(0),
                    ]),

                Section::make(__('Credits Einträge'))
                    ->description(__('Personen, Teams und Projekte die du danken möchtest.'))
                    ->schema([
                        Repeater::make('entries')
                            ->label('')
                            ->schema([
                                TextInput::make('name')
                                    ->label(__('Name'))
                                    ->required()
                                    ->maxLength(100)
                                    ->columnSpan(1),
                                Select::make('category')
                                    ->label(__('Kategorie'))
                                    ->options([
                                        'team' => __('👥 Team'),
                                        'contributor' => __('🛠️ Contributor'),
                                        'donor' => __('💰 Sponsor / Donor'),
                                        'community' => __('🌍 Community'),
                                        'project' => __('📦 Projekt / Tool'),
                                        'special' => __('⭐ Besonderer Dank'),
                                    ])
                                    ->default('contributor')
                                    ->columnSpan(1),
                                TextInput::make('url')
                                    ->label(__('Link (optional)'))
                                    ->url()
                                    ->maxLength(255)
                                    ->placeholder(__('https://...'))
                                    ->columnSpan(1),
                                TextInput::make('avatar_url')
                                    ->label(__('Avatar URL (optional)'))
                                    ->maxLength(255)
                                    ->placeholder(__('https://...avatar.png'))
                                    ->columnSpan(1),
                                self::langTabs('entry_texts', [
                                    'role' => fn ($c) => TextInput::make("role.$c")->label(__('Rolle / Beitrag'))->maxLength(150)
                                        ->placeholder($c === 'de' ? __('z.B. Server Admin, Map Creator, Sponsor...') : ''),
                                    'description' => fn ($c) => Textarea::make("description.$c")->label(__('Beschreibung (optional)'))->rows(2)->maxLength(500),
                                ]),
                            ])
                            ->columns(2)
                            ->collapsible()
                            ->itemLabel(fn (array $state): ?string => ($state['name'] ?? '') . (($r = Localized::pick($state['role'] ?? '', 'de')) !== '' ? ' — ' . $r : ''))
                            ->addActionLabel(__('Person / Projekt hinzufügen'))
                            ->reorderable()
                            ->defaultItems(0),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $data = $this->form->getState();

        $clean = fn ($v) => array_filter((array) $v, fn ($t) => is_string($t) && trim($t) !== '');
        $rows = fn ($list, $fields) => array_values(array_map(function ($r) use ($fields, $clean) {
            foreach ($fields as $f) {
                $r[$f] = $clean($r[$f] ?? []);
            }

            return $r;
        }, (array) $list));

        Setting::set('credits_entries', $rows($data['entries'] ?? [], ['role', 'description']), 'json', 'credits');
        Setting::set('credits_header_text', $clean($data['header_text'] ?? []), 'json', 'credits');
        Setting::set('credits_footer_text', $clean($data['footer_text'] ?? []), 'json', 'credits');
        Setting::set('credits_page_active', $data['is_active'] ?? true, 'boolean', 'credits');
        Setting::set('credits_hall_of_fame', $rows($data['hall_of_fame'] ?? [], ['subtitle', 'text']), 'json', 'credits');
        Setting::set('credits_hall_intro', $clean($data['hall_intro'] ?? []), 'json', 'credits');

        Notification::make()
            ->title(__('Credits gespeichert!'))
            ->success()
            ->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')
                ->label(__('Vorschau'))
                ->icon('heroicon-o-eye')
                ->url(route('credits'))
                ->openUrlInNewTab(),
        ];
    }
}
