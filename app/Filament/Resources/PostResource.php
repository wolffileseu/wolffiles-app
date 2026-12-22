<?php
namespace App\Filament\Resources;

use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Toggle;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use App\Filament\Resources\PostResource\Pages\ListPosts;
use App\Filament\Resources\PostResource\Pages\CreatePost;
use App\Filament\Resources\PostResource\Pages\EditPost;
use App\Filament\Resources\PostResource\Pages;
use App\Models\Clan;
use App\Models\Post;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class PostResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    protected static ?string $model = Post::class;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-newspaper';
    protected static string | \UnitEnum | null $navigationGroup = 'Content';


    public static function form(Schema $schema): Schema
    {
        return $schema->components([

            Section::make(__('Allgemein'))->schema([
                Select::make('type')
                    ->label(__('Typ'))
                    ->options(Post::TYPES)
                    ->default(Post::TYPE_NEWS)
                    ->required()
                    ->live(),
                Select::make('clan_id')
                    ->label(__('Clan'))
                    ->options(Clan::where('is_active', true)->pluck('name', 'id'))
                    ->searchable()
                    ->nullable()
                    ->placeholder(__('Kein Clan (Wolffiles News)'))
                    ->visible(fn(Get $get) => $get('type') !== Post::TYPE_NEWS || true),
            ])->columns(2),

            Section::make(__('Inhalt & Übersetzungen'))->schema([
                TextInput::make('slug')
                    ->maxLength(255)
                    ->hint(__('Leer lassen für automatische Generierung aus DE-Titel'))
                    ->unique(ignoreRecord: true)
                    ->columnSpanFull(),
                Textarea::make('excerpt')
                    ->label(__('Kurzbeschreibung (DE)'))
                    ->rows(3)
                    ->columnSpanFull(),
                Tabs::make('translations')
                    ->columnSpanFull()
                    ->tabs([
                        Tab::make(__('🇩🇪 Deutsch (Standard)'))
                            ->schema([
                                TextInput::make('title')
                                    ->label(__('Titel'))
                                    ->required()
                                    ->maxLength(255),
                                RichEditor::make('content')
                                    ->label(__('Inhalt'))
                                    ->required(),
                            ]),
                        Tab::make(__('🇬🇧 English'))
                            ->schema([
                                TextInput::make('title_translations.en')
                                    ->label(__('Title (EN)'))->maxLength(255),
                                RichEditor::make('content_translations.en')
                                    ->label(__('Content (EN)')),
                            ]),
                        Tab::make(__('🇫🇷 Français'))
                            ->schema([
                                TextInput::make('title_translations.fr')
                                    ->label(__('Titre (FR)'))->maxLength(255),
                                RichEditor::make('content_translations.fr')
                                    ->label(__('Contenu (FR)')),
                            ]),
                        Tab::make(__('🇳🇱 Nederlands'))
                            ->schema([
                                TextInput::make('title_translations.nl')
                                    ->label(__('Titel (NL)'))->maxLength(255),
                                RichEditor::make('content_translations.nl')
                                    ->label(__('Inhoud (NL)')),
                            ]),
                        Tab::make(__('🇵🇱 Polski'))
                            ->schema([
                                TextInput::make('title_translations.pl')
                                    ->label(__('Tytuł (PL)'))->maxLength(255),
                                RichEditor::make('content_translations.pl')
                                    ->label(__('Treść (PL)')),
                            ]),
                        Tab::make(__('🇹🇷 Türkçe'))
                            ->schema([
                                TextInput::make('title_translations.tr')
                                    ->label(__('Başlık (TR)'))->maxLength(255),
                                RichEditor::make('content_translations.tr')
                                    ->label(__('İçerik (TR)')),
                            ]),
                    ]),
                FileUpload::make('featured_image')
                    ->disk('s3')
                    ->directory('posts/images')->visibility('public')
                    ->image()
                    ->imageResizeMode('cover')
                    ->imageCropAspectRatio('16:9')
                    ->imageResizeTargetWidth('1200')
                    ->imageResizeTargetHeight('675')
                    ->label(__('Beitragsbild'))
                    ->columnSpanFull(),
            ])->columns(1),

            // Event Felder
            Section::make(__('Event Details'))
                ->schema([
                    DateTimePicker::make('event_date')
                        ->label(__('Event Datum & Uhrzeit'))
                        ->required(),
                    TextInput::make('event_location')
                        ->label(__('Ort / Server'))
                        ->maxLength(255),
                ])
                ->columns(2)
                ->visible(fn(Get $get) => $get('type') === Post::TYPE_EVENT),

            // Match Felder
            Section::make(__('Match Details'))
                ->schema([
                    TextInput::make('match_opponent')
                        ->label(__('Gegner-Clan'))
                        ->required()
                        ->maxLength(100),
                    TextInput::make('match_result')
                        ->label(__('Ergebnis (z.B. 2:1)'))
                        ->maxLength(50),
                    TextInput::make('match_map')
                        ->label(__('Map'))
                        ->maxLength(100),
                    DateTimePicker::make('event_date')
                        ->label(__('Match Datum')),
                ])
                ->columns(2)
                ->visible(fn(Get $get) => $get('type') === Post::TYPE_MATCH),

            // Rekrutierung Felder
            Section::make(__('Rekrutierung Details'))
                ->schema([
                    Repeater::make('recruitment_requirements')
                        ->label(__('Anforderungen'))
                        ->schema([
                            TextInput::make('requirement')
                                ->label(__('Anforderung'))
                                ->required(),
                        ])
                        ->columnSpanFull(),
                ])
                ->visible(fn(Get $get) => $get('type') === Post::TYPE_RECRUITMENT),

            Section::make(__('Veröffentlichung'))->schema([
                Toggle::make('is_published')->label(__('Veröffentlicht'))->default(false),
                Toggle::make('is_pinned')->label(__('Angepinnt'))->default(false),
                DateTimePicker::make('published_at')->label(__('Veröffentlichungsdatum'))->default(now()),
            ])->columns(3),

        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('featured_image')
                    ->disk('s3')
                    ->label(__('Bild'))
                    ->width(60)
                    ->height(40),
                TextColumn::make('type')
                    ->label(__('Typ'))
                    ->badge()
                    ->color(fn(string $state): string => match($state) {
                        Post::TYPE_NEWS        => 'info',
                        Post::TYPE_EVENT       => 'success',
                        Post::TYPE_MATCH       => 'warning',
                        Post::TYPE_RECRUITMENT => 'danger',
                        default                => 'gray',
                    })
                    ->formatStateUsing(fn(string $state): string => Post::TYPES[$state] ?? $state),
                TextColumn::make('clan.name')
                    ->label(__('Clan'))
                    ->placeholder(__('Wolffiles'))
                    ->searchable(),
                TextColumn::make('title')
                    ->label(__('Titel'))
                    ->searchable()
                    ->sortable(),
                IconColumn::make('is_published')
                    ->label(__('Veröffentlicht'))
                    ->boolean(),
                IconColumn::make('is_pinned')
                    ->label(__('Angepinnt'))
                    ->boolean(),
                TextColumn::make('published_at')
                    ->label(__('Datum'))
                    ->dateTime('d.m.Y'),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label(__('Typ'))
                    ->options(Post::TYPES),
                SelectFilter::make('clan_id')
                    ->label(__('Clan'))
                    ->options(Clan::pluck('name', 'id')),
                TernaryFilter::make('is_published')
                    ->label(__('Veröffentlicht')),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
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
            'index'  => ListPosts::route('/'),
            'create' => CreatePost::route('/create'),
            'edit'   => EditPost::route('/{record}/edit'),
        ];
    }
}
