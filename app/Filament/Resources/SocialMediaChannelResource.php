<?php

namespace App\Filament\Resources;

use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Grid;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\CheckboxList;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use App\Filament\Resources\SocialMediaChannelResource\Pages\ListSocialMediaChannels;
use App\Filament\Resources\SocialMediaChannelResource\Pages\CreateSocialMediaChannel;
use App\Filament\Resources\SocialMediaChannelResource\Pages\EditSocialMediaChannel;
use App\Filament\Resources\SocialMediaChannelResource\Pages;
use App\Models\SocialMediaChannel;
use App\Services\SocialMedia\SocialMediaService;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class SocialMediaChannelResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    protected static ?string $model = SocialMediaChannel::class;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-megaphone';
    protected static ?string $navigationLabel = 'Social Media Broadcast';
    protected static string | \UnitEnum | null $navigationGroup = 'Settings';
    protected static ?int $navigationSort = 50;
    protected static ?string $modelLabel = 'Social Media Channel';
    protected static ?string $pluralModelLabel = 'Social Media Channels';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Channel Configuration'))
                ->description(__('Configure a social media channel for automatic notifications.'))
                ->schema([
                    Grid::make(2)->schema([
                        TextInput::make('name')
                            ->label(__('Channel Name'))
                            ->required()
                            ->placeholder(__('e.g. Discord #announcements, Reddit r/enemyterritory'))
                            ->maxLength(255),

                        Select::make('provider')
                            ->label(__('Platform'))
                            ->options(SocialMediaChannel::PROVIDERS)
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('config', [])),
                    ]),

                    Toggle::make('is_active')
                        ->label(__('Active'))
                        ->default(true)
                        ->helperText(__('Disable to temporarily stop posting to this channel.')),

                    CheckboxList::make('enabled_events')
                        ->label(__('Enabled Events'))
                        ->options(SocialMediaChannel::EVENTS)
                        ->columns(3)
                        ->required()
                        ->helperText(__('Select which events should be posted to this channel.')),

                    TextInput::make('sort_order')
                        ->numeric()
                        ->default(0)
                        ->helperText(__('Lower numbers are processed first.')),
                ]),

            // Dynamic provider config section
            Section::make(__('Provider Settings'))
                ->description(__('API credentials and settings for the selected platform.'))
                ->schema(fn (Get $get) => static::getProviderConfigSchema($get('provider')))
                ->visible(fn (Get $get) => !empty($get('provider'))),

            // Custom message templates
            Section::make(__('Custom Message Templates'))
                ->description(__('Optional: Customize the message format. Use {title}, {description}, {url}, {category}, {uploader}, {author}, {amount}, {donor} as placeholders.'))
                ->collapsible()
                ->collapsed()
                ->schema([
                    Textarea::make('message_template_file')
                        ->label(__('File Approved Template'))
                        ->rows(3)
                        ->placeholder(__('📁 New file: {title} — Category: {category} — {url}'))
                        ->helperText(__('Placeholders: {title}, {description}, {url}, {category}, {file_size}, {uploader}')),

                    Textarea::make('message_template_donation')
                        ->label(__('Donation Template'))
                        ->rows(3)
                        ->placeholder(__('💝 Thank you {donor} for €{amount}!'))
                        ->helperText(__('Placeholders: {amount}, {donor}, {message}')),

                    Textarea::make('message_template_motw')
                            ->label(__('Map of the Week Template'))
                            ->rows(3),
                        Textarea::make('message_template_news')
                        ->label(__('Map of the Week Template'))
                        ->rows(3)
                        ->placeholder(__('🏆 Map of the Week: {title} by {author}'))
                        ->helperText(__('Placeholders: {title}, {description}, {url}, {author}, {download_count}, {rating}')),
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

                TextColumn::make('provider')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => SocialMediaChannel::PROVIDERS[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        'discord' => 'info',
                        'reddit' => 'warning',
                        'twitter' => 'gray',
                        'facebook' => 'primary',
                        default => 'secondary',
                    }),

                IconColumn::make('is_active')
                    ->label(__('Active'))
                    ->boolean(),

                TextColumn::make('enabled_events')
                    ->label(__('Events'))
                    ->formatStateUsing(function ($state) {
                        if (is_array($state)) {
                            return collect($state)->map(fn ($e) => SocialMediaChannel::EVENTS[$e] ?? $e)->implode(', ');
                        }
                        return '-';
                    })
                    ->wrap()
                    ->limit(50),

                TextColumn::make('last_posted_at')
                    ->label(__('Last Posted'))
                    ->since()
                    ->placeholder(__('Never')),

                TextColumn::make('last_error')
                    ->label(__('Status'))
                    ->formatStateUsing(fn (?string $state) => $state ? '❌ Error' : '✅ OK')
                    ->tooltip(fn (?string $state) => $state)
                    ->color(fn (?string $state) => $state ? 'danger' : 'success'),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->filters([
                SelectFilter::make('provider')
                    ->options(SocialMediaChannel::PROVIDERS),
                TernaryFilter::make('is_active')
                    ->label(__('Active')),
            ])
            ->recordActions([
                Action::make('test')
                    ->label(__('Test'))
                    ->icon('heroicon-o-paper-airplane')
                    ->color('info')
                    ->requiresConfirmation()
                    ->modalHeading(__('Test Connection'))
                    ->modalDescription(__('This will send a test message to the channel.'))
                    ->action(function (SocialMediaChannel $record) {
                        $service = app(SocialMediaService::class);
                        $result = $service->testChannel($record);

                        if ($result['success']) {
                            Notification::make()
                                ->success()
                                ->title(__('Connection Successful'))
                                ->body($result['message'])
                                ->send();
                        } else {
                            Notification::make()
                                ->danger()
                                ->title(__('Connection Failed'))
                                ->body($result['message'])
                                ->send();
                        }
                    }),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSocialMediaChannels::route('/'),
            'create' => CreateSocialMediaChannel::route('/create'),
            'edit' => EditSocialMediaChannel::route('/{record}/edit'),
        ];
    }

    /**
     * Generate dynamic config form fields based on provider type.
     */
    protected static function getProviderConfigSchema(?string $provider): array
    {
        if (!$provider) return [];

        $service = app(SocialMediaService::class);
        $fields = $service->getProviderConfigFields($provider);

        return collect($fields)->map(function ($field, $key) {
            $component = match ($field['type'] ?? 'text') {
                'password' => TextInput::make("config.{$key}")
                    ->label($field['label'])
                    ->password()
                    ->revealable(),
                'url' => TextInput::make("config.{$key}")
                    ->label($field['label'])
                    ->url(),
                'textarea' => Textarea::make("config.{$key}")
                    ->label($field['label']),
                default => TextInput::make("config.{$key}")
                    ->label($field['label']),
            };

            if ($field['required'] ?? false) {
                $component = $component->required();
            }

            if (isset($field['placeholder'])) {
                $component = $component->placeholder($field['placeholder']);
            }

            if (isset($field['help'])) {
                $component = $component->helperText($field['help']);
            }

            if (isset($field['default'])) {
                $component = $component->default($field['default']);
            }

            return $component;
        })->values()->toArray();
    }
}
