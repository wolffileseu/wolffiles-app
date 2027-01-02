<?php

namespace App\Filament\Resources;

use Filament\Schemas\Schema;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\FileUpload;
use Filament\Schemas\Components\Grid;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use App\Filament\Resources\LuaScriptResource\Pages\ListLuaScripts;
use App\Filament\Resources\LuaScriptResource\Pages\CreateLuaScript;
use App\Filament\Resources\LuaScriptResource\Pages\EditLuaScript;
use App\Filament\Resources\LuaScriptResource\Pages;
use App\Models\LuaScript;
use App\Models\Category;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class LuaScriptResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    protected static ?string $model = LuaScript::class;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-code-bracket';
    protected static string | \UnitEnum | null $navigationGroup = 'Files';
    protected static ?int $navigationSort = 3;

    public static function getNavigationBadge(): ?string
    {
        return static::getModel()::where('status', 'pending')->count() ?: null;
    }



    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->required()->maxLength(255),
            RichEditor::make('description')->columnSpanFull(),
            Select::make('category_id')
                ->label(__('Category'))
                ->options(Category::where('type', 'lua')->pluck('name', 'id'))
                ->searchable(),
            FileUpload::make('file_path')
                ->label(__('LUA File'))
                ->disk('s3')
                ->directory('lua-scripts')->visibility('public')
                ->downloadable() // sonst kann niemand ein wartendes Skript lesen
                ->acceptedFileTypes(['.lua', 'text/x-lua', 'application/octet-stream'])
                ->required(),
            Grid::make(3)->schema([
                TextInput::make('version')->maxLength(50),
                TextInput::make('min_lua_version')->maxLength(20),
                Select::make('status')->options([
                    'pending' => __('Pending'), 'approved' => __('Approved'),
                    'rejected' => __('Rejected'),
                ])->default('pending')->live(), // sonst erscheint das Feld für den Grund erst nach dem Speichern
            ]),
            CheckboxList::make('compatible_mods')
                ->options([
                    'etpub' => __('ETPub'), 'silent' => __('Silent Mod'),
                    'nitmod' => __('N!tmod'), 'legacy' => __('ET: Legacy'),
                    'jaymod' => __('Jaymod'), 'etjump' => __('ETJump'),
                ]),
            RichEditor::make('installation_guide')
                ->label(__('Installation Guide'))
                ->columnSpanFull(),
            Toggle::make('is_featured'),
            Textarea::make('rejection_reason')->visible(fn (Get $get) => $get('status') === 'rejected'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->searchable()->sortable(),
                TextColumn::make('category.name'),
                TextColumn::make('version'),
                TextColumn::make('status')->badge()->formatStateUsing(fn (string $state) => __(ucfirst($state)))->color(fn (string $state) => match ($state) {
                    'approved' => 'success', 'pending' => 'warning', 'rejected' => 'danger', default => 'gray',
                }),
                TextColumn::make('download_count')->label(__('Downloads'))->sortable(),
                TextColumn::make('user.name')->label(__('Author')),
                TextColumn::make('created_at')->dateTime('d.m.Y'),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                \Filament\Tables\Filters\SelectFilter::make('status')
                    ->options(['pending' => __('Pending'), 'approved' => __('Approved'), 'rejected' => __('Rejected')]),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLuaScripts::route('/'),
            'create' => CreateLuaScript::route('/create'),
            'edit' => EditLuaScript::route('/{record}/edit'),
        ];
    }
}
