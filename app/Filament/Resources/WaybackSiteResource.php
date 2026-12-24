<?php

namespace App\Filament\Resources;

use App\Filament\Resources\WaybackSiteResource\Pages\CreateWaybackSite;
use App\Filament\Resources\WaybackSiteResource\Pages\EditWaybackSite;
use App\Filament\Resources\WaybackSiteResource\Pages\ListWaybackSites;
use App\Models\WaybackSite;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Number;

class WaybackSiteResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    protected static ?string $model = WaybackSite::class;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-archive-box';
    protected static string | \UnitEnum | null $navigationGroup = 'Content';
    protected static ?string $navigationLabel = 'Wayback archive';
    protected static ?string $modelLabel = 'archived website';
    protected static ?string $pluralModelLabel = 'archived websites';
    protected static ?int $navigationSort = 60;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Website'))
                ->columns(2)
                ->schema([
                    TextInput::make('domain')->required()->unique(ignoreRecord: true)
                        ->placeholder('noquarter.org')
                        ->helperText(__('Domain only, without http:// and www.')),
                    TextInput::make('title')->placeholder('No Quarter – ET Mod'),
                    \Filament\Forms\Components\Select::make('category')->label(__('Website category'))
                        ->options(fn () => collect(\App\Services\Wayback\SiteClassifier::CATEGORIES)->mapWithKeys(fn ($c) => [$c => __('wayback.cat_' . $c)])->all())
                        ->placeholder(__('wayback.cat_other')),
                    Textarea::make('description')->rows(2)->columnSpanFull(),
                    \Filament\Forms\Components\Select::make('logo_page_id')->label(__('Logo'))
                        ->helperText(__('Image from the archive shown on the overview. Empty = choose automatically.'))
                        ->searchable()->nullable()->columnSpanFull()
                        ->placeholder(fn (?\App\Models\WaybackSite $record) => $record?->logoPage() ? __('Automatic') . ': ' . $record->logoPage()->path : __('Automatic'))
                        ->getSearchResultsUsing(fn (string $search, ?\App\Models\WaybackSite $record) => $record
                            ? $record->pages()->where('status', 'done')->where('mime', 'like', 'image/%')->where('path', 'like', '%' . $search . '%')
                                ->orderByRaw('length(path)')->limit(50)->get()->mapWithKeys(fn ($p) => [$p->id => $p->host . $p->path])->all()
                            : [])
                        ->getOptionLabelUsing(fn ($value) => ($p = \App\Models\WaybackPage::find($value)) ? $p->host . $p->path : null)
                        ->visibleOn('edit'),
                    \Filament\Forms\Components\Select::make('source')->label(__('Source'))->required()->default('archive.org')
                        ->options(['archive.org' => __('archive.org (Wayback Machine)'), 'live' => __('Live website (own crawler)')])
                        ->helperText(__('Live: for sites that are still online – fetched directly from the site (respects robots.txt, max. 1 request per second). Much faster than archive.org.'))
                        ->live()->columnSpanFull(),
                    DatePicker::make('snapshot_from')->label(__('Snapshots from'))->native(false)->visible(fn ($get) => $get('source') !== 'live'),
                    DatePicker::make('snapshot_to')->label(__('Snapshots until'))->native(false)->visible(fn ($get) => $get('source') !== 'live')
                        ->helperText(__('Important for dead domains: choose a date before the domain expired, otherwise you archive parking pages.')),
                    Toggle::make('include_subdomains')->label(__('Include subdomains (forum., www. …)'))->default(true),
                    Toggle::make('is_public')->label(__('Publicly visible'))->default(true),
                    Toggle::make('import_files')->label(__('Add missing downloads to the file base'))->default(true)
                        ->helperText(__('Maps, mods etc. that Wolffiles does not have yet become pending uploads (with virus scan). Downloads we already have link to our file page.')),
                    \Filament\Forms\Components\Select::make('import_category_id')->label(__('Category for imported files'))
                        ->options(fn () => \App\Models\Category::with('parent')->get()->mapWithKeys(fn ($c) => [$c->id => ($c->parent ? $c->parent->name . ' › ' : '') . $c->name])->sort()->all())
                        ->searchable()->placeholder('ET › Stuff'),
                ]),
            Section::make(__('Status'))
                ->visibleOn('edit')
                ->columns(4)
                ->schema([
                    Placeholder::make('st')->label(__('Status'))->content(fn (?WaybackSite $record) => __(ucfirst((string) $record?->status))),
                    Placeholder::make('pg')->label(__('Pages'))->content(fn (?WaybackSite $record) => $record ? "{$record->pages_done} / {$record->pages_total}" . ($record->pages_failed ? ' (' . __(':n failed', ['n' => $record->pages_failed]) . ')' : '') : '–'),
                    Placeholder::make('sz')->label(__('Size'))->content(fn (?WaybackSite $record) => Number::fileSize((int) $record?->bytes, 1)),
                    Placeholder::make('yr')->label(__('Period'))->content(fn (?WaybackSite $record) => $record?->years() ?? '–'),
                    Placeholder::make('err')->label(__('Last error'))->content(fn (?WaybackSite $record) => $record?->last_error ?: '–')->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('domain')->searchable()->sortable()->weight('bold')
                    ->description(fn (WaybackSite $r) => $r->title)
                    ->url(fn (WaybackSite $r) => $r->url(), true),
                TextColumn::make('category')->label(__('Website category'))->badge()->sortable()
                    ->formatStateUsing(fn ($state) => __('wayback.cat_' . ($state ?: 'other'))),
                TextColumn::make('status')->badge()->sortable()
                    ->formatStateUsing(fn ($state) => __(ucfirst($state)))
                    ->color(fn ($state) => match ($state) {
                        'done' => 'success', 'crawling' => 'warning', 'queued' => 'info', 'error' => 'danger', default => 'gray',
                    }),
                TextColumn::make('pages_done')->label(__('Pages'))->sortable()
                    ->formatStateUsing(fn ($state, WaybackSite $r) => number_format($state, 0, ',', '.') . ' / ' . number_format($r->pages_total, 0, ',', '.')),
                TextColumn::make('bytes')->label(__('Size'))->sortable()->formatStateUsing(fn ($state) => Number::fileSize((int) $state, 1)),
                TextColumn::make('years')->label(__('Period'))->state(fn (WaybackSite $r) => $r->years()),
                IconColumn::make('is_public')->label(__('Public'))->boolean(),
                TextColumn::make('crawled_at')->label(__('Archived'))->since()->sortable(),
            ])
            ->defaultSort('domain')
            ->filters([
                \Filament\Tables\Filters\SelectFilter::make('category')->label(__('Website category'))
                    ->options(fn () => collect(\App\Services\Wayback\SiteClassifier::CATEGORIES)->mapWithKeys(fn ($c) => [$c => __('wayback.cat_' . $c)])->all()),
            ])
            ->poll('15s')
            ->recordActions([
                Action::make('recrawl')
                    ->label(__('Archive again'))
                    ->icon('heroicon-o-arrow-path')
                    ->requiresConfirmation()
                    ->modalDescription(fn (WaybackSite $record) => $record->source === 'live'
                        ? __('Fetches the whole website again directly from the original server.')
                        : __('Fetches the address list from archive.org again and downloads new or changed pages.'))
                    ->action(function (WaybackSite $record) {
                        $record->forceFill(['status' => 'queued', 'last_error' => null])->save();
                        $record->pages()->where('status', 'failed')->update(['status' => 'pending', 'attempts' => 0]);
                        Cache::forget('wayback:sites');
                        Notification::make()->title(__('Queued – archiving starts within a minute.'))->success()->send();
                    }),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWaybackSites::route('/'),
            'create' => CreateWaybackSite::route('/create'),
            'edit' => EditWaybackSite::route('/{record}/edit'),
        ];
    }
}
