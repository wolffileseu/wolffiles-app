<?php

namespace App\Filament\Pages;

use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Forms\Components\ColorPicker;
use App\Models\Setting;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;

/**
 * @property \Filament\Schemas\Schema $form
 */
class SocialLinksSettings extends Page
{
    use \App\Filament\Concerns\TranslatesPageLabels;

    use HasPageShield;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-share';
    protected static string | \UnitEnum | null $navigationGroup = 'Settings';
    protected static ?string $navigationLabel = 'Social Links';
    protected static ?string $title = 'Social Links';
    protected static ?int $navigationSort = 15;
    protected string $view = 'filament.pages.social-links-settings';

    public ?array $data = [];

    public function mount(): void
    {
        $links = Setting::get('social_links', []);
        $isActive = Setting::get('social_links_active', true);
        $position = Setting::get('social_links_position', 'left');

        $this->form->fill([
            'is_active' => $isActive,
            'position' => $position,
            'links' => $links,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Display Settings'))
                    ->schema([
                        Toggle::make('is_active')
                            ->label(__('Show Social Links'))
                            ->default(true),
                        Select::make('position')
                            ->label(__('Position'))
                            ->options([
                                'left' => __('Left Side'),
                                'right' => __('Right Side'),
                            ])
                            ->default('left'),
                    ])->columns(2),

                Section::make(__('Social Links'))
                    ->schema([
                        Repeater::make('links')
                            ->label('')
                            ->schema([
                                Select::make('platform')
                                    ->label(__('Platform'))
                                    ->options([
                                        'discord' => __('Discord'),
                                        'reddit' => __('Reddit'),
                                        'facebook' => __('Facebook'),
                                        'twitter' => __('Twitter / X'),
                                        'youtube' => __('YouTube'),
                                        'twitch' => __('Twitch'),
                                        'github' => __('GitHub'),
                                        'steam' => __('Steam'),
                                        'instagram' => __('Instagram'),
                                        'tiktok' => __('TikTok'),
                                        'mastodon' => __('Mastodon'),
                                        'bluesky' => __('Bluesky'),
                                        'custom' => __('Custom'),
                                    ])
                                    ->required()
                                    ->live(),
                                TextInput::make('url')
                                    ->label(__('URL'))
                                    ->url()
                                    ->required()
                                    ->placeholder(__('https://discord.gg/...')),
                                TextInput::make('label')
                                    ->label(__('Tooltip Label'))
                                    ->placeholder(__('Join our Discord'))
                                    ->maxLength(50),
                                TextInput::make('custom_icon_svg')
                                    ->label(__('Custom SVG Icon (only for Custom platform)'))
                                    ->placeholder(__('<svg>...</svg>'))
                                    ->visible(fn (Get $get) => $get('platform') === 'custom'),
                                ColorPicker::make('color')
                                    ->label(__('Custom Color (optional)'))
                                    ->placeholder(__('Uses platform default')),
                            ])
                            ->columns(2)
                            ->reorderable()
                            ->collapsible()
                            ->itemLabel(fn (array $state): ?string => ucfirst($state['platform'] ?? 'New Link') . ' — ' . ($state['label'] ?? $state['url'] ?? ''))
                            ->defaultItems(0)
                            ->addActionLabel(__('+ Add Social Link')),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $data = $this->form->getState();

        Setting::set('social_links', $data['links'] ?? [], 'json', 'social');
        Setting::set('social_links_active', $data['is_active'] ?? true, 'boolean', 'social');
        Setting::set('social_links_position', $data['position'] ?? 'left', 'string', 'social');

        Notification::make()
            ->title(__('Social Links saved!'))
            ->success()
            ->send();
    }
}
