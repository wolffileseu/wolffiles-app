<?php

namespace App\Filament\Resources;

use Filament\Schemas\Schema;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Str;
use Filament\Schemas\Components\Grid;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Placeholder;
use Illuminate\Support\HtmlString;
use Filament\Schemas\Components\Actions;
use Filament\Actions\Action;
use App\Models\WikiMedia;
use Filament\Forms\Components\FileUpload;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use App\Services\Wiki\WikiMediaService;
use Throwable;
use Filament\Forms\Components\ViewField;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\DateTimePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use App\Filament\Resources\WikiArticleResource\Pages\ListWikiArticles;
use App\Filament\Resources\WikiArticleResource\Pages\CreateWikiArticle;
use App\Filament\Resources\WikiArticleResource\Pages\EditWikiArticle;
use App\Filament\Resources\WikiArticleResource\Pages;
use App\Models\WikiArticle;
use App\Models\WikiCategory;
use App\Services\Wiki\WikitextParser;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Notifications\Notification;

class WikiArticleResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    protected static ?string $model = WikiArticle::class;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-book-open';
    protected static string | \UnitEnum | null $navigationGroup = 'Wiki & Tutorials';
    protected static ?string $navigationLabel = 'Wiki Articles';
    protected static ?int $navigationSort = 1;

    public static function getNavigationBadge(): ?string
    {
        return static::getModel()::waiting()->count() ?: null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }


    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Wiki Article')->tabs([

                // ===== TAB 1: HAUPTDATEN =====
                Tab::make(__('Hauptdaten'))
                    ->icon('heroicon-o-identification')
                    ->schema([
                        TextInput::make('title')
                            ->label(__('Titel'))
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Set $set, Get $get, ?string $state, ?WikiArticle $record) {
                                if (!$record && $state) {
                                    $set('slug', Str::slug($state));
                                }
                            })
                            ->columnSpanFull(),

                        Select::make('locale')
                            ->label(__('Sprache des Haupttexts'))
                            ->options(static::languages())
                            ->default('en')
                            ->required()
                            // Mit mehreren Sprachen würde der Haupttext sonst eine Übersetzung überschreiben
                            ->disabled(fn (?WikiArticle $record) => $record && $record->translations()->count() > 1)
                            ->columnSpanFull(),

                        Grid::make(3)->schema([
                            TextInput::make('slug')
                                ->maxLength(255)
                                ->required()
                                ->hint(__('URL-Pfad: /wiki/{slug}')),

                            Select::make('namespace')
                                ->options([
                                    'main'     => __('Main (Standardartikel)'),
                                    'help'     => __('Help: (Hilfe-Seiten)'),
                                    'template' => __('Template: (Vorlagen)'),
                                ])
                                ->default('main')
                                ->required(),

                            Select::make('wiki_category_id')
                                ->label(__('Hauptkategorie (legacy)'))
                                ->options(WikiCategory::where('is_active', true)->pluck('name', 'id'))
                                ->searchable()
                                ->hint(__('Optional. Auto-Sync aus [[Category:X]] im Wikitext.')),
                        ]),

                        Textarea::make('excerpt')
                            ->rows(2)
                            ->hint(__('Kurzbeschreibung. Wird automatisch generiert falls leer.'))
                            ->columnSpanFull(),
                    ]),

                // ===== TAB 2: WIKITEXT + PREVIEW =====
                Tab::make(__('Wikitext'))
                    ->icon('heroicon-o-pencil-square')
                    ->schema([
                        Placeholder::make('wikitext_help')
                            ->label('')
                            ->content(new HtmlString(
                                '<div style="background:#1f2937; padding:0.75rem 1rem; border-radius:4px; font-size:13px; color:#d1d5db;">'
                                . '<strong style="color:#fbbf24;">Wikitext-Syntax:</strong> '
                                . '<code>== Heading ==</code> · '
                                . '<code>&#39;&#39;&#39;bold&#39;&#39;&#39;</code> · '
                                . '<code>&#39;&#39;italic&#39;&#39;</code> · '
                                . '<code>[[Link]]</code> · '
                                . '<code>[[Link|Text]]</code> · '
                                . '<code>* Liste</code> · '
                                . '<code>[[Category:Name]]</code> · '
                                . '<code>__TOC__</code>'
                                . '</div>'
                            ))
                            ->columnSpanFull(),

                        // ----- Bild-Einfuegen-Action -----
                        Actions::make([
                            Action::make('insertImage')
                                ->label(__('Bild einfügen'))
                                ->icon('heroicon-o-photo')
                                ->color('primary')
                                ->modalHeading(__('🖼 Bild ins Wikitext einfügen'))
                                ->modalDescription(__('Wähle ein Bild aus dem Pool oder lade ein neues hoch.'))
                                ->modalWidth('2xl')
                                ->modalSubmitActionLabel(__('Einfügen'))
                                ->schema([
                                    Tabs::make('imageSource')->tabs([

                                        Tab::make(__('Aus Pool'))
                                            ->icon('heroicon-o-photo')
                                            ->schema([
                                                Select::make('pool_media_id')
                                                    ->label(__('Vorhandenes Bild'))
                                                    ->placeholder(__('Bild aus Pool wählen oder suchen…'))
                                                    ->searchable()
                                                    ->options(fn () => WikiMedia::query()
                                                        ->where('type', 'image')
                                                        ->orderByDesc('id')
                                                        ->limit(50)
                                                        ->pluck('filename', 'id')
                                                        ->toArray())
                                                    ->getSearchResultsUsing(function (string $search) {
                                                        $like = '%' . $search . '%';
                                                        return WikiMedia::query()
                                                            ->where('type', 'image')
                                                            ->where(function ($q) use ($like) {
                                                                $q->where('filename', 'like', $like)
                                                                  ->orWhere('caption', 'like', $like);
                                                            })
                                                            ->limit(30)
                                                            ->pluck('filename', 'id')
                                                            ->toArray();
                                                    })
                                                    ->getOptionLabelUsing(fn ($value) => WikiMedia::find($value)?->filename)
                                                    ->live(),

                                                Placeholder::make('pool_preview')
                                                    ->label('')
                                                    ->content(function (Get $get) {
                                                        $id = $get('pool_media_id');
                                                        if (! $id) {
                                                            return new HtmlString(
                                                                '<div style="color:#9ca3af; font-style:italic; padding:1rem; text-align:center;">Wähle ein Bild oben, um eine Vorschau zu sehen.</div>'
                                                            );
                                                        }
                                                        $m = WikiMedia::find($id);
                                                        if (! $m) return '';
                                                        return new HtmlString(
                                                            '<div style="text-align:center; padding:0.5rem 0;">'
                                                            . '<img src="' . htmlspecialchars($m->url, ENT_QUOTES) . '" alt="" '
                                                            . 'style="max-width:100%; max-height:240px; border-radius:6px; border:1px solid rgba(255,255,255,0.1);" />'
                                                            . '<div style="margin-top:0.5rem; color:#9ca3af; font-size:12px;">'
                                                            . htmlspecialchars($m->filename) . ' · ' . htmlspecialchars($m->file_size_formatted)
                                                            . '</div></div>'
                                                        );
                                                    }),
                                            ]),

                                        Tab::make(__('Neu hochladen'))
                                            ->icon('heroicon-o-arrow-up-tray')
                                            ->schema([
                                                FileUpload::make('upload_file')
                                                    ->label(__('Bild-Datei'))
                                                    ->image()
                                                    ->maxSize(8 * 1024) // 8 MB in KB
                                                    ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/gif', 'image/webp'])
                                                    ->directory('tmp-wiki-uploads')
                                                    ->disk('public')
                                                    ->helperText(__('PNG / JPG / GIF / WEBP, max 8 MB. Wird beim Einfügen automatisch in den Wiki-Pool übernommen.')),
                                            ]),

                                    ]),

                                    Section::make(__('Anzeige-Optionen'))
                                        ->collapsible()
                                        ->schema([
                                            TextInput::make('caption')
                                                ->label(__('Bildunterschrift'))
                                                ->placeholder(__('z.B. „ETF Hauptmenü mit allen Slots"'))
                                                ->columnSpanFull(),
                                            Select::make('size')
                                                ->label(__('Größe'))
                                                ->options([
                                                    'thumb-200'  => __('Thumb · 200px'),
                                                    'thumb-400'  => __('Thumb · 400px (Standard)'),
                                                    'thumb-600'  => __('Thumb · 600px'),
                                                    'thumb-only' => __('Thumb · Standardgröße'),
                                                    'full'       => __('Volle Breite'),
                                                ])
                                                ->default('thumb-400')
                                                ->required(),
                                            Select::make('align')
                                                ->label(__('Ausrichtung'))
                                                ->options([
                                                    'none'   => __('Standard'),
                                                    'left'   => __('Links'),
                                                    'right'  => __('Rechts'),
                                                    'center' => __('Zentriert'),
                                                ])
                                                ->default('none'),
                                        ])->columns(2),
                                ])
                                ->action(function (array $data, $livewire): void {
                                    // 1) Bild bestimmen — Pool oder neu hochgeladen
                                    $media = null;

                                    if (! empty($data['upload_file'])) {
                                        $tmpRel = is_array($data['upload_file']) ? reset($data['upload_file']) : $data['upload_file'];
                                        if ($tmpRel) {
                                            $abs = Storage::disk('public')->path($tmpRel);
                                            if (file_exists($abs)) {
                                                $file = new UploadedFile(
                                                    $abs,
                                                    basename($tmpRel),
                                                    mime_content_type($abs) ?: 'image/png',
                                                    null,
                                                    true
                                                );
                                                try {
                                                    $media = (new WikiMediaService())
                                                        ->store($file, auth()->id());
                                                } catch (Throwable $e) {
                                                    Notification::make()
                                                        ->title(__('Upload fehlgeschlagen'))
                                                        ->body($e->getMessage())
                                                        ->danger()->send();
                                                    return;
                                                }
                                                @unlink($abs);
                                            }
                                        }
                                    } elseif (! empty($data['pool_media_id'])) {
                                        $media = WikiMedia::find($data['pool_media_id']);
                                    }

                                    if (! $media) {
                                        Notification::make()
                                            ->title(__('Kein Bild gewählt'))
                                            ->body(__('Wähle ein Bild aus dem Pool oder lade eines neu hoch.'))
                                            ->warning()->send();
                                        return;
                                    }

                                    // 2) Snippet bauen
                                    $opts = [];
                                    switch ($data['size'] ?? 'thumb-400') {
                                        case 'thumb-200':  $opts[] = 'thumb'; $opts[] = '200px'; break;
                                        case 'thumb-400':  $opts[] = 'thumb'; $opts[] = '400px'; break;
                                        case 'thumb-600':  $opts[] = 'thumb'; $opts[] = '600px'; break;
                                        case 'thumb-only': $opts[] = 'thumb'; break;
                                        case 'full':       /* nichts */ break;
                                    }
                                    if (in_array($data['align'] ?? 'none', ['left', 'right', 'center'], true)) {
                                        $opts[] = $data['align'];
                                    }
                                    if (! empty($data['caption'])) {
                                        $opts[] = $data['caption'];
                                    }

                                    $snippet = '[[File:' . $media->filename
                                        . (count($opts) > 0 ? '|' . implode('|', $opts) : '')
                                        . ']]';

                                    // 3) An den CM6-Editor schicken (Livewire dispatch -> Window-Event)
                                    $livewire->dispatch('wikitext-insert', snippet: $snippet);

                                    Notification::make()
                                        ->title(__('Bild eingefügt'))
                                        ->body($snippet)
                                        ->success()->send();
                                }),
                        ])->columnSpanFull(),

                        Grid::make(2)->schema([
                            ViewField::make('wikitext')
                                ->label(__('Wikitext-Quelle'))
                                ->view('forms.components.wikitext-editor')
                                ->live(debounce: 800)
                                ->afterStateUpdated(function (Set $set, ?string $state) {
                                    $set('_preview', static::renderPreview((string) $state));
                                }),

                            Placeholder::make('_preview')
                                ->label(__('Live-Vorschau'))
                                ->content(function (Get $get) {
                                    $wt = (string) $get('wikitext');
                                    if (trim($wt) === '') {
                                        return new HtmlString(
                                            '<div style="color:#9ca3af; font-style:italic;">Schreibe Wikitext links — Vorschau erscheint hier.</div>'
                                        );
                                    }
                                    return new HtmlString(
                                        '<div class="wiki-skin"><div class="wiki-bodycontent" style="background:#1f2937; color:#e5e7eb; padding:1rem; border-radius:4px; max-height:600px; overflow-y:auto;">'
                                        . static::renderPreview($wt)
                                        . '</div></div>'
                                    );
                                }),
                        ]),

                        TextInput::make('change_summary')
                            ->label(__('Änderungs-Zusammenfassung'))
                            ->maxLength(255)
                            ->hint(__('Wird in Revisionshistorie angezeigt'))
                            ->columnSpanFull()
                            ->dehydrated(false), // wird nicht in DB gespeichert, nur via request()->input() im Observer gelesen
                    ]),

                // ===== TAB 3: TRANSLATIONS =====
                Tab::make(__('Übersetzungen'))
                    ->icon('heroicon-o-language')
                    ->schema([
                        Placeholder::make('translations_help')
                            ->label('')
                            ->content(new HtmlString(
                                '<div style="background:#1f2937; padding:0.5rem 0.75rem; border-radius:4px; font-size:12px; color:#9ca3af;">'
                                . e(__('Der Haupttext steht im Tab „Wikitext“. Hier nur die weiteren Sprachen.'))
                                . '</div>'
                            ))
                            ->columnSpanFull(),

                        Repeater::make('translations')
                            ->relationship(modifyQueryUsing: fn ($query) => $query->whereHas('article', fn ($a) => $a->whereColumn('wiki_articles.locale', '!=', 'wiki_article_translations.locale')))
                            ->schema([
                                Select::make('locale')
                                    ->options(fn (Get $get) => array_diff_key(static::languages(), [$get('../../locale') => 1]))
                                    ->required()
                                    ->distinct(),
                                TextInput::make('title')->required()->maxLength(255),
                                Textarea::make('wikitext')
                                    ->rows(12)
                                    ->extraInputAttributes(['style' => 'font-family: monospace; font-size: 13px;']),
                            ])
                            ->columns(1)
                            ->collapsible()
                            ->itemLabel(fn (array $state): ?string =>
                                ($state['locale'] ?? '?') . ' — ' . ($state['title'] ?? 'Neu')
                            )
                            ->defaultItems(0)
                            ->addActionLabel(__('+ Sprache hinzufügen'))
                            ->columnSpanFull(),
                    ]),

                // ===== TAB 4: MEDIA =====
                Tab::make(__('Anhänge'))
                    ->icon('heroicon-o-paper-clip')
                    ->schema([
                        FileUpload::make('attachments')
                            ->disk('s3')
                            ->directory('wiki/attachments')->visibility('public')
                            ->multiple()
                            ->maxFiles(10)
                            ->maxSize(51200)
                            ->acceptedFileTypes(['application/pdf', 'application/zip', 'application/x-rar-compressed', 'video/mp4', 'video/webm'])
                            ->label(__('Anhänge (PDF, ZIP, Videos)'))
                            ->columnSpanFull(),
                    ]),

                // ===== TAB 5: SETTINGS =====
                Tab::make(__('Einstellungen'))
                    ->icon('heroicon-o-cog-6-tooth')
                    ->schema([
                        Select::make('status')
                            ->options([
                                'draft'     => __('📝 Entwurf'),
                                'pending'   => __('⏳ Wartet auf Review'),
                                'published' => __('✅ Veröffentlicht'),
                                'archived'  => __('📦 Archiviert'),
                            ])
                            ->default('draft')
                            ->required(),
                        TagsInput::make('tags')
                            ->separator(',')
                            ->hint(__('z.B. ET, Mapping, ETPub')),
                        Grid::make(2)->schema([
                            Toggle::make('is_featured')->label(__('Featured')),
                            Toggle::make('is_locked')->label(__('Locked (keine Edits)')),
                        ]),
                        DateTimePicker::make('published_at')->default(now()),
                    ]),

                // ===== TAB 6: REVISIONS =====
                Tab::make(__('Versionshistorie'))
                    ->icon('heroicon-o-clock')
                    ->schema([
                        Placeholder::make('revision_info')
                            ->label('')
                            ->content(function (?WikiArticle $record) {
                                if (!$record) return 'Speichere den Artikel um Revisionen zu sehen.';
                                $revisions = $record->revisions()->with('user')->limit(20)->get();
                                if ($revisions->isEmpty()) return 'Noch keine Revisionen.';
                                $html = '<div class="space-y-1">';
                                foreach ($revisions as $rev) {
                                    $html .= '<div style="padding:0.4rem; border-bottom:1px solid #374151; font-size:13px;">';
                                    $html .= '<strong>v' . $rev->revision_number . '</strong> — ';
                                    $html .= htmlspecialchars($rev->user->name ?? 'Unbekannt');
                                    $html .= ' — ' . $rev->created_at->format('d.m.Y H:i');
                                    if ($rev->change_summary) {
                                        $html .= ' — <em style="color:#9ca3af;">' . htmlspecialchars($rev->change_summary) . '</em>';
                                    }
                                    $html .= '</div>';
                                }
                                $html .= '</div>';
                                return new HtmlString($html);
                            })
                            ->columnSpanFull(),
                    ])->visibleOn('edit'),

            ])->columnSpanFull(),
        ]);
    }

    /** @return array<string, string> */
    protected static function languages(): array
    {
        return collect(WikiArticle::LOCALES)->mapWithKeys(fn ($l) => [$l => config("languages.{$l}.name")])->all();
    }

    /** Vorgeschlagene Änderungen mit Vergleich zum jetzigen Text */
    protected static function changesHtml(WikiArticle $record): HtmlString
    {
        return new HtmlString($record->pendingEdits()->with('user')->get()->map(function ($edit) use ($record) {
            $now = $record->translation($edit->locale);
            $diff = (new \App\Services\Wiki\WikitextDiff)->renderSideBySide(
                "{$now?->title}\n\n{$now?->wikitext}", "{$edit->title}\n\n{$edit->wikitext}");

            return '<p style="margin:0.75rem 0;"><strong>#' . $edit->id . ' ' . e($edit->user?->name ?? '?') . '</strong> · ' . e($edit->locale)
                . ' · ' . $edit->created_at->format('d.m.Y H:i') . ($edit->change_summary ? ' · <em>' . e($edit->change_summary) . '</em>' : '') . '</p>'
                . '<div style="overflow:auto; max-height:60vh;">' . $diff . '</div>';
        })->implode(''));
    }

    /**
     * Render-Helper für Live-Preview.
     */
    protected static function renderPreview(string $wikitext): string
    {
        if (trim($wikitext) === '') return '';
        try {
            $parser = WikitextParser::make(['locale' => app()->getLocale(), 'namespace' => 'main']);
            return \App\Services\Wiki\WikiHtml::present($parser->parse($wikitext)->html, app()->getLocale());
        } catch (Throwable $e) {
            return '<div style="color:#ef4444;">Render-Fehler: ' . htmlspecialchars($e->getMessage()) . '</div>';
        }
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->searchable()->sortable()->limit(50),
                TextColumn::make('namespace')->badge()->sortable(),
                TextColumn::make('category.name')->badge()->sortable()->label(__('Cat')),
                TextColumn::make('user.name')->label(__('Autor'))->sortable(),
                TextColumn::make('status')->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'published' => 'success',
                        'pending'   => 'warning',
                        'draft'     => 'gray',
                        'archived'  => 'danger',
                        default     => 'gray',
                    }),
                TextColumn::make('view_count')->sortable()->label(__('Views')),
                TextColumn::make('revision_count')->label(__('Rev'))->sortable(),
                IconColumn::make('is_featured')->boolean(),
                IconColumn::make('is_redirect')->boolean()->label('↪'),
                TextColumn::make('updated_at')->dateTime('d.m.Y')->sortable(),
            ])
            ->defaultSort('updated_at', 'desc')
            ->filters([
                \Filament\Tables\Filters\Filter::make('waiting')->label(__('⏳ Wartet auf Review'))->query(fn ($query) => $query->waiting()),
                SelectFilter::make('status')
                    ->options(['draft' => __('Draft'), 'pending' => __('Pending'), 'published' => __('Published'), 'archived' => __('Archived')]),
                SelectFilter::make('namespace')
                    ->options(['main' => __('Main'), 'help' => __('Help'), 'template' => __('Template')]),
                SelectFilter::make('wiki_category_id')
                    ->label(__('Category'))
                    ->options(WikiCategory::pluck('name', 'id')),
            ])
            ->recordActions([
                Action::make('approve')
                    ->authorize('update')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (WikiArticle $record) => $record->status === 'pending')
                    ->action(function (WikiArticle $record) {
                        $record->update(['status' => 'published', 'published_at' => now(), 'approved_by' => auth()->id()]);
                        Notification::make()->title(__('Article published!'))->success()->send();
                    }),
                Action::make('changes')
                    ->label(__('Änderungen prüfen'))
                    ->icon('heroicon-o-clipboard-document-check')
                    ->color('warning')
                    ->authorize('update')
                    ->visible(fn (WikiArticle $record) => $record->pendingEdits()->exists())
                    ->modalWidth('7xl')
                    ->modalContent(fn (WikiArticle $record) => static::changesHtml($record))
                    ->schema([
                        Select::make('edit')
                            ->label(__('Änderung'))
                            ->options(fn (WikiArticle $record) => $record->pendingEdits()->with('user')->get()
                                ->mapWithKeys(fn ($e) => [$e->id => "#{$e->id} " . ($e->user?->name ?? '?') . " ({$e->locale})"]))
                            ->default(fn (WikiArticle $record) => $record->pendingEdits()->value('id'))
                            ->required(),
                        Select::make('decision')
                            ->label(__('Entscheidung'))
                            ->options(['approve' => __('Approve'), 'reject' => __('Reject')])
                            ->default('approve')
                            ->required(),
                    ])
                    ->action(function (WikiArticle $record, array $data) {
                        $edit = $record->pendingEdits()->findOrFail($data['edit']);
                        $data['decision'] === 'approve' ? $edit->approve(auth()->id()) : $edit->reject(auth()->id());
                        Notification::make()->title($data['decision'] === 'approve' ? __('Änderung übernommen') : __('Änderung abgelehnt'))->success()->send();
                    }),
                Action::make('view')
                    ->icon('heroicon-o-eye')
                    ->url(fn (WikiArticle $record) => route('wiki.show', $record->slug))
                    ->openUrlInNewTab(),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => ListWikiArticles::route('/'),
            'create' => CreateWikiArticle::route('/create'),
            'edit'   => EditWikiArticle::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteKeyName(): string
    {
        return 'slug';
    }
}
