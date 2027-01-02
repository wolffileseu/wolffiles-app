<?php

namespace App\Filament\Resources;

use App\Filament\Resources\BadgeResource\Pages\CreateBadge;
use App\Filament\Resources\BadgeResource\Pages\EditBadge;
use App\Filament\Resources\BadgeResource\Pages\ListBadges;
use App\Filament\Resources\BadgeResource\RelationManagers\UsersRelationManager;
use App\Models\Badge;
use App\Services\AchievementService;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class BadgeResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    protected static ?string $model = Badge::class;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-trophy';
    protected static string | \UnitEnum | null $navigationGroup = 'Community';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(255)->helperText(__('Built-in badges show their translated name and description instead.')),
            Textarea::make('description'),
            Select::make('criteria_type')->label(__('Criteria type'))->options(self::types())->default('manual')->required()->selectablePlaceholder(false),
            TextInput::make('criteria_value')->label(__('Goal'))->integer()->minValue(1)->maxValue(4294967295)->default(1)->required()
                ->helperText(__('The badge is awarded from this number on. Raising it later takes the badge away from nobody.')),
            Select::make('group')->label(__('Group'))->options(self::groups())->default('special')->required()->selectablePlaceholder(false),
            Select::make('tier')->label(__('Tier'))->options(self::tiers())->default(1)->required()->selectablePlaceholder(false),
            TextInput::make('icon')->maxLength(8)->helperText(__('An emoji for badges of your own. Empty: the symbol of the group.')),
            ColorPicker::make('color')->default('#FFD700'),
            Toggle::make('is_secret')->label(__('Secret'))->helperText(__('Name and goal stay hidden until it is earned.')),
            Toggle::make('is_active')->default(true)->helperText(__('Switched off: nobody new gets it, everyone who has it keeps it.')),
            TextInput::make('sort_order')->integer()->default(0),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')->formatStateUsing(fn (Badge $record) => $record->label())->sortable()->searchable(),
                TextColumn::make('group')->label(__('Group'))->formatStateUsing(fn (string $state) => self::groups()[$state] ?? $state)->sortable(),
                TextColumn::make('tier')->label(__('Tier'))->formatStateUsing(fn (int $state) => self::tiers()[$state] ?? $state)->sortable(),
                TextColumn::make('criteria_type')->label(__('Criteria type'))->formatStateUsing(fn (string $state) => self::types()[$state] ?? $state)->badge(),
                TextColumn::make('criteria_value')->label(__('Goal'))->numeric(),
                TextColumn::make('users_count')->counts('users')->label(__('Awarded'))->sortable(),
                IconColumn::make('is_secret')->label(__('Secret'))->boolean()->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_active')->boolean(),
            ])
            ->filters([SelectFilter::make('group')->label(__('Group'))->options(self::groups())])
            ->recordActions([EditAction::make()]);
    }

    /** @return array<string, string> genau die Arten, die der AchievementService auswertet */
    private static function types(): array
    {
        return array_map(fn (string $label) => __($label), AchievementService::TYPES);
    }

    private static function groups(): array
    {
        return collect(AchievementService::groups())->mapWithKeys(fn (string $g) => [$g => __("badges.group.{$g}")])->all();
    }

    private static function tiers(): array
    {
        return collect(range(1, 5))->mapWithKeys(fn (int $t) => [$t => __("badges.tier.{$t}")])->all();
    }

    public static function getRelations(): array
    {
        return [UsersRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBadges::route('/'),
            'create' => CreateBadge::route('/create'),
            'edit' => EditBadge::route('/{record}/edit'),
        ];
    }
}
