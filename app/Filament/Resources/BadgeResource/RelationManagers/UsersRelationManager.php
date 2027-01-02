<?php

namespace App\Filament\Resources\BadgeResource\RelationManagers;

use App\Models\Badge;
use App\Models\User;
use App\Services\AchievementService;
use Filament\Actions\Action;
use Filament\Actions\DetachAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Wer das Abzeichen hat. Von Hand vergeben und zurücknehmen geht nur bei Abzeichen mit „Manuelle Zuweisung“. */
class UsersRelationManager extends RelationManager
{
    use \App\Filament\Concerns\TranslatesRelationManagerTitle;

    protected static string $relationship = 'users';

    protected static ?string $title = 'Awarded';

    protected static ?string $recordTitleAttribute = 'name';

    public function table(Table $table): Table
    {
        /** @var Badge $badge */
        $badge = $this->getOwnerRecord();
        $manual = fn () => $badge->criteria_type === 'manual' && auth()->user()->can('update', $badge);

        return $table
            ->defaultSort('user_badges.earned_at', 'desc')
            ->columns([
                TextColumn::make('name')->label(__('User'))->searchable(),
                TextColumn::make('pivot.earned_at')->label(__('Earned at'))->dateTime('d.m.Y H:i'),
            ])
            ->headerActions([
                Action::make('award')->label(__('Award badge'))->icon('heroicon-o-trophy')->visible($manual)
                    ->schema([
                        Select::make('user_id')->label(__('User'))->required()->searchable()
                            ->getSearchResultsUsing(fn (string $search) => User::where('is_active', true)->where('name', 'like', "%{$search}%")->orderBy('name')->limit(30)->pluck('name', 'id')->all())
                            ->getOptionLabelUsing(fn ($value) => User::find($value)?->name),
                    ])
                    ->action(function (array $data) use ($badge) {
                        $user = User::find($data['user_id']);
                        $done = $user && AchievementService::award($user, $badge->slug);
                        Notification::make()->title($done ? __('Badge awarded') : __('Not awarded: the user already has it, or user or badge are switched off.'))
                            ->status($done ? 'success' : 'warning')->send();
                    }),
            ])
            ->recordActions([DetachAction::make()->visible($manual)]);
    }
}
