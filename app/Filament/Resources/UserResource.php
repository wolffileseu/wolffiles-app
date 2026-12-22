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
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable(),
                TextColumn::make('roles.name')->badge(),
                TextColumn::make('total_uploads')->sortable(),
                IconColumn::make('is_active')->boolean(),
                TextColumn::make('last_login_at')->dateTime('d.m.Y H:i'),
                TextColumn::make('created_at')->dateTime('d.m.Y'),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([DeleteBulkAction::make()]);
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
