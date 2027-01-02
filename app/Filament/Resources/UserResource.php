<?php

namespace App\Filament\Resources;

use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\CheckboxList;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteBulkAction;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages;
use App\Models\User;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class UserResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    protected static ?string $model = User::class;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-users';
    protected static string | \UnitEnum | null $navigationGroup = 'Community';


    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Spam check'))
                ->icon('heroicon-o-shield-exclamation')
                ->iconColor(fn (?User $record) => ($record?->spam_score ?? 0) >= \App\Services\Spam\StopForumSpam::threshold() ? 'danger' : 'gray')
                ->description(__('Why this profile is (or is not) considered spam'))
                ->visibleOn('edit')
                ->columnSpanFull()
                ->collapsible()
                ->collapsed(fn (?User $record) => ($record?->spam_score ?? 0) < \App\Services\Spam\StopForumSpam::threshold())
                ->schema([
                    \Filament\Schemas\Components\View::make('filament.users.spam-details'),
                ]),
            Section::make(__('Account'))
                ->columns(2)
                ->schema([
                    TextInput::make('name')->required(),
                    TextInput::make('email')->email()->required()->unique(ignoreRecord: true),
                    TextInput::make('password')->password()->required()->hiddenOn('edit'),
                    Select::make('roles')->relationship('roles', 'name')->multiple()->preload(),
                    Toggle::make('is_active')->default(true),
                    Toggle::make('is_trusted_uploader')->label(__('Trusted Uploader')),
                    Select::make('locale')
                        ->options(['en'=>__('English'),'de'=>__('Deutsch'),'fr'=>__('Français'),'nl'=>__('Nederlands'),'pl'=>__('Polski'),'tr'=>__('Türkçe')])
                        ->default('en'),
                    TextInput::make('total_uploads')->numeric()->label(__('Total Uploads')),
                    TextInput::make('total_downloads')->numeric()->label(__('Total Downloads')),
                ]),
            Section::make(__('Öffentliches Profil'))
                ->columns(2)
                ->schema([
                    Textarea::make('bio')->columnSpanFull()->rows(3),
                    TextInput::make('website')->url()->placeholder(__('https://')),
                    TextInput::make('clan')->placeholder(__('z.B. |ETI|Clan')),
                    TextInput::make('discord_username')->label(__('Discord Username')),
                    TextInput::make('telegram_username')->label(__('Telegram Username'))->placeholder(__('@username')),
                    CheckboxList::make('favorite_games')
                        ->label(__('Lieblingsspiele'))
                        ->options(['et'=>__('Wolfenstein: ET'),'rtcw'=>__('Return to Castle Wolfenstein'),'etl'=>__('ET: Legacy')])
                        ->columns(3)
                        ->columnSpanFull(),
                ]),
            Section::make(__('Statistiken & Aktivität'))
                ->columns(2)
                ->collapsed()
                ->schema([
                    TextInput::make('last_login_at')->label(__('Letzter Login'))->disabled(),
                    TextInput::make('last_activity_at')->label(__('Letzte Aktivität'))->disabled(),
                    TextInput::make('created_at')->label(__('Registriert am'))->disabled(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $threshold = \App\Services\Spam\StopForumSpam::threshold();

        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable(),
                TextColumn::make('roles.name')->badge(),
                TextColumn::make('total_uploads')->sortable(),
                TextColumn::make('spam_score')
                    ->label(__('Spam'))
                    ->badge()
                    ->sortable()
                    ->formatStateUsing(fn ($state) => $state === null ? '—' : rtrim(rtrim(number_format((float) $state, 1, ',', ''), '0'), ',') . ' %')
                    ->color(fn ($state) => match (true) {
                        $state === null => 'gray',
                        $state >= $threshold => 'danger',
                        $state > 0 => 'warning',
                        default => 'success',
                    })
                    ->tooltip(fn (User $record) => $record->spam_checked_at
                        ? __('Checked with stopforumspam.com on :date', ['date' => $record->spam_checked_at->format('d.m.Y H:i')])
                        : __('Not checked yet')),
                IconColumn::make('is_active')->boolean(),
                IconColumn::make('email_verified_at')->label(__('Verified'))->boolean()
                    ->getStateUsing(fn (User $record) => $record->email_verified_at !== null)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('last_login_at')->dateTime('d.m.Y H:i')->sortable()->placeholder(__('Never')),
                TextColumn::make('created_at')->dateTime('d.m.Y')->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                \Filament\Tables\Filters\Filter::make('spam_suspect')
                    ->label(__('Spam suspect (stopforumspam.com)'))
                    ->query(fn ($query) => $query->where('spam_score', '>=', $threshold)),
                \Filament\Tables\Filters\Filter::make('never_logged_in')
                    ->label(__('Never logged in'))
                    ->query(fn ($query) => $query->whereNull('last_login_at')),
                \Filament\Tables\Filters\Filter::make('no_content')
                    ->label(__('No uploads or comments'))
                    ->query(fn ($query) => $query->where('total_uploads', 0)
                        ->whereDoesntHave('comments')),
                \Filament\Tables\Filters\TernaryFilter::make('is_active')->label(__('Active')),
            ])
            ->recordActions([
                EditAction::make(),
                \Filament\Actions\Action::make('spamCheck')
                    ->authorize('update')
                    ->label(__('Check for spam'))
                    ->icon('heroicon-o-shield-exclamation')
                    ->color('gray')
                    ->action(function (User $record) {
                        $ip = \Illuminate\Support\Facades\DB::table('activity_logs')->where('user_id', $record->id)
                            ->whereNotNull('ip_address')->orderByRaw("action = 'register' desc")->orderBy('id')->value('ip_address');
                        $res = app(\App\Services\Spam\StopForumSpam::class)->check($ip, $record->email, $record->name);
                        if ($res === null) {
                            \Filament\Notifications\Notification::make()->title(__('stopforumspam.com is not reachable'))->warning()->send();

                            return;
                        }
                        $record->forceFill(['spam_score' => $res['score'], 'spam_checked_at' => now(), 'spam_details' => $res])->saveQuietly();
                        \Filament\Notifications\Notification::make()
                            ->title(__('Spam score: :score %', ['score' => $res['score']]))
                            ->color($res['score'] >= \App\Services\Spam\StopForumSpam::threshold() ? 'danger' : 'success')
                            ->send();
                    }),
            ])
            ->toolbarActions([
                \Filament\Actions\BulkActionGroup::make([
                    \Filament\Actions\BulkAction::make('deactivate')
                        ->visible(fn () => auth()->user()?->can('update_user'))
                        ->label(__('Disable accounts'))
                        ->icon('heroicon-o-no-symbol')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalDescription(__('Disabled accounts can no longer log in. Nothing is deleted.'))
                        ->action(function (\Illuminate\Support\Collection $records) {
                            $n = $records->reject(fn (User $u) => $u->hasRole(config('filament-shield.super_admin.name')) || $u->is(auth()->user()))
                                ->each(fn (User $u) => $u->forceFill(['is_active' => false])->saveQuietly())->count();
                            \Filament\Notifications\Notification::make()->title(__(':count accounts disabled', ['count' => $n]))->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    \Filament\Actions\BulkAction::make('activate')
                        ->visible(fn () => auth()->user()?->can('update_user'))
                        ->label(__('Enable accounts'))
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->action(fn (\Illuminate\Support\Collection $records) => $records->each(fn (User $u) => $u->forceFill(['is_active' => true])->saveQuietly()))
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
