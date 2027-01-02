<?php

namespace App\Filament\Resources;

use Filament\Schemas\Schema;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Placeholder;
use Illuminate\Support\Facades\Storage;
use Exception;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Actions\EditAction;
use Filament\Actions\Action;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\BulkAction;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use App\Filament\Resources\FileResource\RelationManagers\RelatedBotsRelationManager;
use App\Filament\Resources\FileResource\RelationManagers\RelatedMapsRelationManager;
use App\Filament\Resources\FileResource\Pages\ListFiles;
use App\Filament\Resources\FileResource\Pages\CreateFile;
use App\Filament\Resources\FileResource\Pages\EditFile;
use App\Filament\Resources\FileResource\Pages;
use App\Models\File;
use App\Models\Tag;
use App\Services\DiscordWebhookService;
use App\Services\SocialMedia\SocialMediaService;
use App\Support\FileFamily;
use App\Support\VersionSuggestions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class FileResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    public static function getNavigationBadge(): ?string
    {
        $n = static::getModel()::where('status', 'pending')->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    protected static ?string $model = File::class;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-document-arrow-up';
    protected static string | \UnitEnum | null $navigationGroup = 'Files';
    protected static ?int $navigationSort = 1;



    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('File')->tabs([

                // Tab 1: Content
                Tab::make(__('Content'))->schema([
                    TextInput::make('title')->required()->maxLength(255),
                    TextInput::make('slug')->maxLength(255)->unique(ignoreRecord: true),
                    Select::make('category_id')
                        ->relationship(
                            name: 'category',
                            titleAttribute: 'name',
                            modifyQueryUsing: fn ($query) => $query->with('parent')->orderBy('parent_id')->orderBy('sort_order')->orderBy('name'),
                        )
                        ->getOptionLabelFromRecordUsing(fn ($record) => $record->parent ? "{$record->parent->name} → {$record->name}" : $record->name)
                        ->searchable()
                        ->preload()
                        ->required(),
                    Select::make('user_id')
                        ->relationship('user', 'name')
                        ->searchable()
                        ->required(),
                    Textarea::make('description')->rows(4),
                    RichEditor::make('description_html')->label(__('Description (Rich)')),
                ])->columns(2),

                // Hinweis der Redaktion (gelber Kasten über der Beschreibung)
                Tab::make(__('Notice'))->schema([
                    Placeholder::make('notice_help')->label('')
                        ->content('Wird als gelber Hinweis über der Beschreibung gezeigt. Datei, Beschreibung und Readme bleiben unverändert. Leere Sprache = Englisch, sonst Deutsch.'),
                    ...collect(['de', 'en', 'fr', 'nl', 'pl', 'tr'])->map(fn ($l) => Textarea::make("notice_translations.{$l}")->label(strtoupper($l))->rows(2))->all(),
                ]),

                // Tab 2: File Info
                Tab::make(__('File Info'))->schema([
                    TextInput::make('file_name'),
                    TextInput::make('file_size')->numeric(),
                    TextInput::make('file_hash')->label(__('SHA256')),
                    TextInput::make('map_name'),
                    TextInput::make('version'),
                    TextInput::make('original_author'),
                    TextInput::make('released')->label('Erschienen')->placeholder('2004-05-17, 2004-05 oder 2004')
                        ->maxLength(10)->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                            if (filled($value) && File::formatReleased($value) === null) {
                                $fail('Bitte als JJJJ-MM-TT, JJJJ-MM oder JJJJ angeben.');
                            }
                        }),
                    Select::make('map_type')->label('Spielart')
                        ->options(collect(File::MAP_TYPES)->map(fn ($icon, $type) => $icon.' '.__('messages.map_type_'.$type))->all()),
                    TextInput::make('youtube_id')->label('YouTube-Video')->placeholder('https://www.youtube.com/watch?v=…')
                        ->helperText('Adresse des Videos einfügen. Es erscheint bei den Bildern.')
                        ->dehydrateStateUsing(fn ($state) => File::youtubeIdFrom($state))
                        ->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                            if (filled($value) && File::youtubeIdFrom($value) === null) {
                                $fail('Das ist keine YouTube-Adresse.');
                            }
                        }),
                    Toggle::make('released_approx')->label('Datum nur geschätzt (ca.)'),
                    Select::make('game')
                        ->options([
                            'ET' => __('Enemy Territory'),
                            'RtCW' => __('Return to Castle Wolfenstein'),
                            'ET Quake Wars' => __('ET: Quake Wars'),
                            'ET-Domination' => __('ET-Domination'),
                            'ETFortress' => __('ETFortress'),
                            'True Combat Elite' => __('True Combat Elite'),
                            'Wolf Classic' => __('Wolf Classic'),
                            'Wolfenstein' => __('Wolfenstein'),
                        ])
                        ->default('ET'),
                ])->columns(2),

                // Tab 3: Tags
                Tab::make(__('Tags'))->schema([
                    Select::make('tags')
                        ->label(__('Tags'))
                        ->multiple()
                        ->relationship('tags', 'name')
                        ->preload()
                        ->searchable()
                        ->createOptionForm([
                            TextInput::make('name')
                                ->required()
                                ->maxLength(50)
                                ->unique('tags', 'name'),
                        ])
                        ->helperText(__('Select existing tags or create new ones. Use tags like Objective, Frag, Trickjump, Sniper, etc.')),

                    Placeholder::make('suggested_tags')
                        ->label(__('Suggested Tags'))
                        ->content('Map Type: Objective, Frag, Trickjump, Deathmatch, CTF, Last Man Standing — Style: Sniper, Panzer, Rifle, CQB, Indoor, Outdoor — Size: Small, Medium, Large — Theme: WW2, Desert, Snow, Urban, Forest, Beach, Night — Quality: Final, Beta, Competitive, Fun Map'),
                ]),

                // Tab 4: Screenshots
                Tab::make(__('Screenshots'))->schema([
                    Placeholder::make('current_screenshots')
                        ->label(__('Current Screenshots'))
                        ->content(function (?File $record): HtmlString {
                            if (!$record || $record->screenshots->isEmpty()) {
                                return new HtmlString('<p class="text-gray-500">No screenshots yet.</p>');
                            }

                            $html = '<div style="display: flex; flex-wrap: wrap; gap: 12px;">';
                            foreach ($record->screenshots as $screenshot) {
                                try {
                                    $url = Storage::disk('s3')->temporaryUrl($screenshot->path, now()->addHour());
                                    $html .= '<div style="position: relative;">';
                                    $html .= '<img src="' . e($url) . '" style="width: 160px; height: 100px; object-fit: cover; border-radius: 8px; border: 1px solid #374151;">';
                                    $html .= '<span style="position: absolute; bottom: 4px; left: 4px; background: rgba(0,0,0,0.7); color: white; font-size: 10px; padding: 2px 6px; border-radius: 4px;">#' . $screenshot->id . '</span>';
                                    $html .= '</div>';
                                } catch (Exception $e) {
                                    $html .= '<div style="width: 160px; height: 100px; background: #374151; border-radius: 8px; display: flex; align-items: center; justify-content: center; color: #9CA3AF; font-size: 12px;">Error</div>';
                                }
                            }
                            $html .= '</div>';
                            return new HtmlString($html);
                        })
                        ->visible(fn (?File $record) => $record !== null),

                    FileUpload::make('new_screenshots')
                        ->label(__('Add Screenshots'))
                        ->helperText(__('Upload additional screenshots. Existing screenshots will be kept.'))
                        ->multiple()
                        ->image()
                        ->maxSize(10240)
                        ->maxFiles(10)
                        ->disk('s3')
                        ->directory('screenshots/temp')
                        ->visibility('public')
                        ->dehydrated(false),

                    TextInput::make('delete_screenshot_ids')
                        ->label(__('Delete Screenshots (IDs)'))
                        ->helperText(__('Enter screenshot IDs to delete, separated by commas (e.g. "12,15,18"). See IDs on images above.'))
                        ->placeholder(__('e.g. 12,15,18'))
                        ->dehydrated(false),
                ]),

                // Tab 5: Status
                Tab::make(__('Status'))->schema([
                    Select::make('status')
                        ->options(['pending' => __('Pending'), 'approved' => __('Approved'), 'rejected' => __('Rejected')])
                        ->required(),
                    Textarea::make('rejection_reason'),
                    Toggle::make('is_featured'),
                    TextInput::make('featured_label')->maxLength(50),
                    Toggle::make('virus_clean'),
                    TextInput::make('virus_scan_result'),
                ])->columns(2),

            ])->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('title')->searchable()->sortable()->limit(40),
                TextColumn::make('user.name')->label(__('Uploader'))->sortable(),
                TextColumn::make('category.name')->sortable(),
                TextColumn::make('game')->badge()->sortable(),
                TextColumn::make('tags.name')
                    ->label(__('Tags'))
                    ->badge()
                    ->color('warning')
                    ->separator(', ')
                    ->limit(30)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('file_size')
                    ->formatStateUsing(fn ($state) => $state ? number_format($state / 1048576, 1) . ' MB' : '-'),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'pending' => 'warning',
                        'approved' => 'success',
                        'rejected' => 'danger',
                        default => 'gray',
                    }),
                IconColumn::make('virus_clean')->boolean(),
                TextColumn::make('download_count')->sortable(),
                TextColumn::make('family_id')->label(__('Versions'))->badge()->sortable()
                    ->formatStateUsing(fn ($state, File $record) => (int) $state === $record->id ? __('Newest') : '→ #'.$state)
                    ->toggleable(),
                TextColumn::make('version_suggestion')->label(__('New version of'))->badge()->color('info')->limit(40)->toggleable()
                    ->state(fn (File $record) => $record->versionSuggestion()?->other->display_title)
                    ->description(fn (File $record) => $record->versionSuggestion()?->by_uploader ? __('says the uploader') : null),
                TextColumn::make('created_at')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->modifyQueryUsing(fn ($query) => $query->with('versionSuggestions.other'))
            ->defaultSort('created_at', 'desc')
            ->defaultPaginationPageOption(25)
            ->filters([
                SelectFilter::make('status')
                    ->options(['pending' => __('Pending'), 'approved' => __('Approved'), 'rejected' => __('Rejected')]),
                SelectFilter::make('category_id')
                    ->relationship(
                        name: 'category',
                        titleAttribute: 'name',
                        modifyQueryUsing: fn ($query) => $query->with('parent')->orderBy('parent_id')->orderBy('sort_order')->orderBy('name'),
                    )
                    ->getOptionLabelFromRecordUsing(fn ($record) => $record->parent ? "{$record->parent->name} → {$record->name}" : $record->name)
                    ->label(__('Category')),
                SelectFilter::make('game')
                    ->options([
                        'ET' => __('Enemy Territory'),
                        'RtCW' => __('RtCW'),
                        'ET Quake Wars' => __('ET Quake Wars'),
                    ]),
                SelectFilter::make('tags')
                    ->relationship('tags', 'name')
                    ->multiple()
                    ->preload()
                    ->label(__('Tags')),
                Filter::make('version_suggestion')->label(__('Possible new versions'))->query(fn ($query) => $query->whereHas('versionSuggestions')),
            ])
            ->recordActions([
                EditAction::make(),

                Action::make('approve')
                    ->label(__('Approve'))
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
        /** @var \App\Models\File $record */
                    ->visible(fn (File $record) => $record->status === 'pending')
                    ->requiresConfirmation()
                    ->action(function (File $record) {
                        $record->update([
                            'status' => 'approved',
                            'reviewed_by' => auth()->id(),
                            'reviewed_at' => now(),
                            'published_at' => $record->published_at ?? now(),
                        ]);
                        DiscordWebhookService::notifyFileApproved($record);
                        app(SocialMediaService::class)->broadcastFileApproved($record);
                        Notification::make()->title(__('File approved!'))->success()->send();
                    }),

                Action::make('reject')
                    ->label(__('Reject'))
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
        /** @var \App\Models\File $record */
                    ->visible(fn (File $record) => $record->status === 'pending')
                    ->schema([
                        Textarea::make('rejection_reason')
                            ->label(__('Reason'))
                            ->required(),
                    ])
                    ->action(function (File $record, array $data) {
                        $record->update([
                            'status' => 'rejected',
                            'rejection_reason' => $data['rejection_reason'],
                            'reviewed_by' => auth()->id(),
                            'reviewed_at' => now(),
                        ]);
                        Notification::make()->title(__('File rejected.'))->warning()->send();
                    }),

                ...self::versionSuggestionActions(),

                Action::make('leave_family')
                    ->label(__('Separate version'))
                    ->icon('heroicon-o-scissors')
                    ->color('gray')
                    ->visible(fn (File $record) => $record->family_id !== null)
                    ->authorize('update')
                    ->requiresConfirmation()
                    ->modalDescription(__('The file gets its own card in the lists again. Nothing is deleted.'))
                    ->action(function (File $record) {
                        FileFamily::leave($record->id);
                        Notification::make()->title(__('Version separated.'))->success()->send();
                    }),
            ])
            ->toolbarActions([
                DeleteBulkAction::make(),

                // Versionen derselben Map: eine Karte in den Listen, alle Downloads auf einer Seite
                BulkAction::make('join_versions')
                    ->label(__('Join as versions'))
                    ->icon('heroicon-o-square-3-stack-3d')
                    ->color('primary')
                    ->authorizeIndividualRecords('update')
                    ->modalDescription(__('The lists then show only the newest version, its page shows all downloads. Every file keeps its page, comments and ratings.'))
                    ->schema(fn (Collection $records) => [
                        Radio::make('newest')
                            ->label(__('Which one is the newest version?'))
                            ->options($records->mapWithKeys(fn (File $f) => [$f->id => "#{$f->id} {$f->display_title} ({$f->file_name})"])->all())
                            ->required(),
                    ])
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records, array $data) {
                        $count = $records->contains('id', (int) $data['newest']) ? FileFamily::join((int) $data['newest'], $records->modelKeys()) : 0;
                        $count
                            ? Notification::make()->title(__(':count versions joined.', ['count' => $count]))->success()->send()
                            : Notification::make()->title(__('Please select at least two files.'))->warning()->send();
                    }),

                BulkAction::make('bulk_approve')
                    ->label(__('Approve Selected'))
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records) {
                        $count = 0;
                        foreach ($records as $record) {
        /** @var File $record */
                            if ($record->status === 'pending') {
                                $record->update([
                                    'status' => 'approved',
                                    'reviewed_by' => auth()->id(),
                                    'reviewed_at' => now(),
                                    'published_at' => $record->published_at ?? now(),
                                ]);
                                DiscordWebhookService::notifyFileApproved($record);
                                app(SocialMediaService::class)->broadcastFileApproved($record);
                                $count++;
                            }
                        }
                        Notification::make()->title("{$count} files approved!")->success()->send();
                    }),

                BulkAction::make('bulk_reject')
                    ->label(__('Reject Selected'))
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->form([
                        Textarea::make('rejection_reason')
                            ->label(__('Reason (applies to all)'))
                            ->required(),
                    ])
                    ->requiresConfirmation()
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records, array $data) {
                        $count = 0;
                        foreach ($records as $record) {
        /** @var File $record */
                            if ($record->status === 'pending') {
                                $record->update([
                                    'status' => 'rejected',
                                    'rejection_reason' => $data['rejection_reason'],
                                    'reviewed_by' => auth()->id(),
                                    'reviewed_at' => now(),
                                ]);
                                $count++;
                            }
                        }
                        Notification::make()->title("{$count} files rejected.")->warning()->send();
                    }),

                BulkAction::make('bulk_tag')
                    ->label(__('Add Tags'))
                    ->icon('heroicon-o-tag')
                    ->color('warning')
                    ->form([
                        Select::make('tags')
                            ->label(__('Tags to add'))
                            ->multiple()
                            ->options(Tag::pluck('name', 'id'))
                            ->searchable()
                            ->preload()
                            ->createOptionForm([
                                TextInput::make('name')->required()->maxLength(50),
                            ])
                            ->createOptionUsing(function (array $data) {
                                $tag = Tag::firstOrCreate(
                                    ['slug' => Str::slug($data['name'])],
                                    ['name' => $data['name']]
                                );
                                return $tag->id;
                            }),
                    ])
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records, array $data) {
                        if (!empty($data['tags'])) {
                            foreach ($records as $record) {
        /** @var File $record */
                                $record->tags()->syncWithoutDetaching($data['tags']);
                            }
                            Notification::make()->title('Tags added to ' . $records->count() . ' files!')->success()->send();
                        }
                    }),
            ]);
    }

    /** „Als neue Version von … übernehmen“ und „Nicht zusammengehörig“, für die Liste und die Bearbeiten-Seite. */
    public static function versionSuggestionActions(): array
    {
        return [
            Action::make('accept_version')
                ->label(fn (File $record) => __('Accept as new version of :title', ['title' => Str::limit((string) $record->versionSuggestion()?->other->display_title, 40)]))
                ->icon('heroicon-o-square-3-stack-3d')
                ->color('info')
                ->visible(fn (File $record) => $record->versionSuggestion() !== null)
                ->authorize('update')
                ->modalDescription(__('The lists then show only the newest version, its page shows all downloads. Every file keeps its page, comments and ratings.'))
                ->schema(function (File $record) {
                    $other = $record->versionSuggestion()?->other;

                    return [Radio::make('newest')
                        ->label(__('Which one is the newest version?'))
                        ->options(collect([$record, $other])->filter()->mapWithKeys(fn (File $f) => [$f->id => "#{$f->id} {$f->display_title} ({$f->file_name})"])->all())
                        ->default($other && $record->released && $other->released > $record->released ? $other->id : $record->id)
                        ->required()];
                })
                ->action(function (File $record, array $data) {
                    $other = $record->versionSuggestion()?->other;
                    $count = $other ? VersionSuggestions::join((int) $data['newest'] === $other->id ? $other : $record, [$record->id, $other->id]) : 0;
                    $record->refresh();
                    $count
                        ? Notification::make()->title(__(':count versions joined.', ['count' => $count]))->success()->send()
                        : Notification::make()->title(__('This suggestion is no longer valid.'))->warning()->send();
                }),

            Action::make('dismiss_version')
                ->label(__('Not related'))
                ->icon('heroicon-o-x-mark')
                ->color('gray')
                ->visible(fn (File $record) => $record->versionSuggestion() !== null)
                ->authorize('update')
                ->requiresConfirmation()
                ->modalDescription(__('The two files are never suggested as versions again.'))
                ->action(function (File $record) {
                    if ($other = $record->versionSuggestion()?->other) {
                        VersionSuggestions::dismiss([$record->id, $other->id], auth()->id());
                    }
                    $record->refresh();
                    Notification::make()->title(__('Remembered.'))->success()->send();
                }),
        ];
    }

    public static function getRelations(): array
    {
        return [
            RelatedBotsRelationManager::class,
            RelatedMapsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFiles::route('/'),
            'create' => CreateFile::route('/create'),
            'edit' => EditFile::route('/{record}/edit'),
        ];
    }
}