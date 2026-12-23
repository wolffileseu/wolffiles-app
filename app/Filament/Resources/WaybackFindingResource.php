<?php

namespace App\Filament\Resources;

use App\Filament\Resources\WaybackFindingResource\Pages\ListWaybackFindings;
use App\Models\WaybackFinding;
use App\Services\Wayback\MalwareScanner;
use App\Services\Wayback\WaybackUrl;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class WaybackFindingResource extends Resource
{
    protected static ?string $model = WaybackFinding::class;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-shield-exclamation';
    protected static string | \UnitEnum | null $navigationGroup = 'Content';
    protected static ?string $navigationLabel = 'Wayback malware';
    protected static ?string $modelLabel = 'malware finding';
    protected static ?string $pluralModelLabel = 'malware findings';
    protected static ?int $navigationSort = 61;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = WaybackFinding::where('action', 'blocked')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('site.domain')->label(__('Website'))->searchable()->sortable(),
                TextColumn::make('page.path')->label(__('Address'))->limit(50)->searchable()
                    ->url(fn (WaybackFinding $r) => $r->page ? WaybackUrl::to($r->page->host, $r->page->path) : null, true),
                TextColumn::make('rule')->label(__('Finding'))->badge()
                    ->formatStateUsing(fn ($state) => __(MalwareScanner::RULES[$state] ?? $state)),
                TextColumn::make('action')->label(__('Action'))->badge()
                    ->color(fn ($state) => match ($state) { 'blocked' => 'danger', 'allowed' => 'gray', default => 'warning' })
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'blocked' => __('Blocked'), 'allowed' => __('Released'), default => __('Removed when served'),
                    }),
                TextColumn::make('snippet')->label(__('Excerpt'))->limit(80)->tooltip(fn ($state) => $state)->fontFamily('mono')->size('xs'),
                TextColumn::make('created_at')->label(__('Found'))->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('action')->label(__('Action'))->options([
                    'blocked' => __('Blocked'), 'cleaned' => __('Removed when served'), 'allowed' => __('Released'),
                ]),
                SelectFilter::make('site_id')->label(__('Website'))->relationship('site', 'domain'),
            ])
            ->recordActions([
                Action::make('release')->label(__('Release'))->icon('heroicon-o-lock-open')->color('gray')
                    ->visible(fn (WaybackFinding $r) => $r->action === 'blocked')
                    ->requiresConfirmation()
                    ->modalDescription(__('Only release the file if you are sure it is a false alarm. Visitors can then download it again.'))
                    ->action(function (WaybackFinding $r) {
                        $r->update(['action' => 'allowed']);
                        $r->page?->forceFill(['scan_status' => 'allowed'])->saveQuietly();
                        Notification::make()->title(__('Released'))->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListWaybackFindings::route('/')];
    }
}
