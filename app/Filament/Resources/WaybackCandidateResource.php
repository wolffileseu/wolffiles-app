<?php

namespace App\Filament\Resources;

use App\Filament\Resources\WaybackCandidateResource\Pages\ListWaybackCandidates;
use App\Models\WaybackCandidate;
use App\Models\WaybackSite;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/** Websites aus Datei-Readmes (Clans, Mapper, Mods) – Vorschläge fürs Wayback-Archiv */
class WaybackCandidateResource extends Resource
{
    protected static ?string $model = WaybackCandidate::class;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-light-bulb';
    protected static string | \UnitEnum | null $navigationGroup = 'Content';
    protected static ?string $navigationLabel = 'Wayback suggestions';
    protected static ?string $modelLabel = 'website suggestion';
    protected static ?string $pluralModelLabel = 'website suggestions';
    protected static ?int $navigationSort = 62;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = WaybackCandidate::where('status', 'checked')->count();

        return $n ? (string) $n : null;
    }

    private static function year(?string $ts): string
    {
        return $ts ? substr($ts, 0, 4) : '–';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('mentions', 'desc')
            ->columns([
                TextColumn::make('domain')->label(__('Website'))->searchable()->sortable()
                    ->url(fn (WaybackCandidate $r) => 'https://web.archive.org/web/*/' . $r->domain . '/*', true)
                    ->description(fn (WaybackCandidate $r) => $r->note),
                TextColumn::make('mentions')->label(__('Files'))->sortable()->alignEnd(),
                TextColumn::make('first_capture')->label(__('From'))->formatStateUsing(fn ($state) => self::year($state))->sortable(),
                TextColumn::make('last_capture')->label(__('Until'))->formatStateUsing(fn ($state) => self::year($state))->sortable(),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->color(fn ($state) => match ($state) { 'checked' => 'success', 'added' => 'info', 'missing', 'ignored' => 'gray', default => 'warning' })
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'checked' => __('Available at archive.org'), 'missing' => __('Not at archive.org'), 'added' => __('In the archive'),
                        'ignored' => __('Ignored'), default => __('Not checked yet'),
                    }),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->default('checked')->options([
                    'checked' => __('Available at archive.org'), 'new' => __('Not checked yet'), 'missing' => __('Not at archive.org'),
                    'added' => __('In the archive'), 'ignored' => __('Ignored'),
                ]),
            ])
            ->recordActions([
                Action::make('add')->label(__('Add to archive'))->icon('heroicon-o-plus')->color('success')
                    ->visible(fn (WaybackCandidate $r) => $r->status === 'checked' && ! str_contains($r->domain, '/'))
                    ->schema([
                        TextInput::make('title')->label(__('Title'))->required()->maxLength(191),
                        \Filament\Forms\Components\Select::make('category')->label(__('Website category'))->required()
                            ->options(fn () => collect(\App\Services\Wayback\SiteClassifier::CATEGORIES)->mapWithKeys(fn ($c) => [$c => __('wayback.cat_' . $c)])->all()),
                        DatePicker::make('snapshot_to')->label(__('Snapshots until'))->native(false)
                            ->helperText(__('Last date before the site was closed, parked or taken over by someone else.')),
                        Toggle::make('include_subdomains')->label(__('Include subdomains (forum., www. …)'))->default(true),
                    ])
                    ->fillForm(fn (WaybackCandidate $r) => [
                        'title' => $r->domain,
                        'category' => $r->category ?: \App\Services\Wayback\SiteClassifier::guessCategory($r->domain),
                        'snapshot_to' => $r->last_capture ? substr($r->last_capture, 0, 4) . '-12-31' : null,
                    ])
                    ->action(function (WaybackCandidate $r, array $data) {
                        $site = WaybackSite::firstOrCreate(['domain' => $r->domain], [
                            'title' => $data['title'], 'category' => $data['category'] ?? null, 'source' => 'archive.org', 'snapshot_to' => $data['snapshot_to'] ?? null,
                            'include_subdomains' => (bool) $data['include_subdomains'], 'import_files' => false,
                            'status' => 'queued', 'is_public' => true,
                        ]);
                        $r->update(['status' => 'added', 'site_id' => $site->id]);
                        Cache::forget('wayback:sites');
                        Notification::make()->title(__('Added to archive'))->success()->send();
                    }),
                Action::make('ignore')->label(__('Ignore'))->icon('heroicon-o-eye-slash')->color('gray')
                    ->visible(fn (WaybackCandidate $r) => $r->status !== 'added' && $r->status !== 'ignored')
                    ->action(fn (WaybackCandidate $r) => $r->update(['status' => 'ignored'])),
            ])
            ->toolbarActions([
                BulkAction::make('ignore')->label(__('Ignore'))->icon('heroicon-o-eye-slash')
                    ->action(fn (Collection $records) => $records->each(fn ($r) => $r->status !== 'added' && $r->update(['status' => 'ignored']))),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListWaybackCandidates::route('/')];
    }
}
