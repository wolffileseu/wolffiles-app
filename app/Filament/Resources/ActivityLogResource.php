<?php

namespace App\Filament\Resources;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\Filter;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use App\Filament\Resources\ActivityLogResource\Pages\ListActivityLogs;
use App\Filament\Resources\ActivityLogResource\Pages;
use App\Models\ActivityLog;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ActivityLogResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    protected static ?string $model = ActivityLog::class;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-clock';
    protected static string | \UnitEnum | null $navigationGroup = 'Analytics';
    protected static ?int $navigationSort = 3;
    protected static ?string $navigationLabel = 'Activity Log';


    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('Time'))
                    ->dateTime('d.m.Y H:i:s')
                    ->sortable()
                    ->size('sm'),
                TextColumn::make('user.name')
                    ->label(__('User'))
                    ->default('System / Guest')
                    ->searchable()
                    ->size('sm'),
                BadgeColumn::make('action')
                    ->colors([
                        'success' => fn ($state) => in_array($state, ['upload', 'approve', 'register', 'wiki_submit', 'tutorial_submit']),
                        'danger' => fn ($state) => in_array($state, ['reject', 'delete', 'comment_delete', 'login_failed']),
                        'warning' => fn ($state) => in_array($state, ['rate', 'report', 'unfavorite']),
                        'info' => fn ($state) => in_array($state, ['download', 'comment', 'favorite', 'search', 'fastdl_download']),
                        'primary' => fn ($state) => in_array($state, ['login', 'logout', 'profile_update', 'settings_change']),
                        'gray' => fn ($state) => in_array($state, ['contact', 'poll_vote']),
                    ])
                    ->formatStateUsing(fn ($state) => match($state) {
                        'login' => '🔑 Login',
                        'logout' => '🚪 Logout',
                        'register' => '🆕 Register',
                        'login_failed' => '❌ Login Failed',
                        'upload' => '📤 Upload',
                        'download' => '📥 Download',
                        'approve' => '✅ Approve',
                        'reject' => '❌ Reject',
                        'delete' => '🗑️ Delete',
                        'edit' => '✏️ Edit',
                        'comment' => '💬 Comment',
                        'comment_delete' => '💬🗑️ Comment Del',
                        'rate' => '⭐ Rate',
                        'favorite' => '❤️ Favorite',
                        'unfavorite' => '💔 Unfavorite',
                        'report' => '🚩 Report',
                        'search' => '🔍 Search',
                        'contact' => '📬 Contact',
                        'poll_vote' => '📊 Poll Vote',
                        'profile_update' => '👤 Profile',
                        'settings_change' => '⚙️ Settings',
                        'wiki_submit' => '📖 Wiki',
                        'tutorial_submit' => '📖 Tutorial',
                        'donation' => '💰 Donation',
                        'fastdl_download' => '🚀 FastDL',
                        'fastdl_upload' => '🚀 FastDL Up',
                        default => ucfirst(str_replace('_', ' ', $state)),
                    }),
                TextColumn::make('subject_type')
                    ->label(__('Type'))
                    ->formatStateUsing(fn ($state) => $state ? class_basename($state) : '-')
                    ->size('sm'),
                TextColumn::make('description')
                    ->label(__('Details'))
                    ->limit(80)
                    ->wrap()
                    ->size('sm'),
                TextColumn::make('ip_address')
                    ->label(__('IP'))
                    ->size('sm')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('properties')
                    ->label(__('Data'))
                    ->formatStateUsing(function ($state) {
                        if (!$state) return '-';
                        $props = is_array($state) ? $state : json_decode($state, true);
                        if (!$props || !is_array($props)) return is_scalar($props) ? (string)$props : '-';
                        $parts = [];
                        foreach ($props as $k => $v) {
                            if (is_array($v)) $v = json_encode($v);
                            if (strlen($v) > 50) $v = substr($v, 0, 50) . '...';
                            $parts[] = "{$k}: {$v}";
                        }
                        return implode(' · ', $parts);
                    })
                    ->size('sm')
                    ->wrap()
                    ->toggleable(isToggledHiddenByDefault: false),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('action')
                    ->options([
                        // Auth
                        'login' => __('🔑 Login'),
                        'logout' => __('🚪 Logout'),
                        'register' => __('🆕 Register'),
                        'login_failed' => __('❌ Login Failed'),
                        // Files
                        'upload' => __('📤 Upload'),
                        'download' => __('📥 Download'),
                        'approve' => __('✅ Approve'),
                        'reject' => __('❌ Reject'),
                        'delete' => __('🗑️ Delete'),
                        'edit' => __('✏️ Edit'),
                        // Community
                        'comment' => __('💬 Comment'),
                        'comment_delete' => __('💬🗑️ Comment Delete'),
                        'rate' => __('⭐ Rate'),
                        'favorite' => __('❤️ Favorite'),
                        'unfavorite' => __('💔 Unfavorite'),
                        'report' => __('🚩 Report'),
                        // User Actions
                        'search' => __('🔍 Search'),
                        'contact' => __('📬 Contact'),
                        'poll_vote' => __('📊 Poll Vote'),
                        'profile_update' => __('👤 Profile Update'),
                        // Content
                        'wiki_submit' => __('📖 Wiki Submit'),
                        'tutorial_submit' => __('📖 Tutorial Submit'),
                        // Finance
                        'donation' => __('💰 Donation'),
                        // FastDL
                        'fastdl_download' => __('🚀 FastDL Download'),
                        'fastdl_upload' => __('🚀 FastDL Upload'),
                    ])
                    ->multiple()
                    ->label(__('Action')),
                Filter::make('has_user')
                    ->label(__('Logged-in Users Only'))
                    ->query(fn ($query) => $query->whereNotNull('user_id')),
                Filter::make('today')
                    ->label(__('Today'))
                    ->query(fn ($query) => $query->whereDate('created_at', today())),
                Filter::make('this_week')
                    ->label(__('This Week'))
                    ->query(fn ($query) => $query->where('created_at', '>=', now()->startOfWeek())),
            ])
            ->recordActions([
                Action::make('view_details')
                    ->label(__('Details'))
                    ->icon('heroicon-o-eye')
                    ->modalHeading(fn ($record) => 'Activity Log #' . $record->id)
                    ->modalContent(fn ($record) => view('filament.modals.activity-log-detail', ['log' => $record]))
                    ->modalSubmitAction(false),
            ])
            ->toolbarActions([
                BulkAction::make('delete_selected')
                    ->label(__('Delete Selected'))
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->action(fn ($records) => $records->each->delete()),
            ])
            ->poll('30s');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListActivityLogs::route('/'),
        ];
    }
}
