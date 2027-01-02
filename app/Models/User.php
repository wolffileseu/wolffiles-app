<?php

namespace App\Models;

use App\Models\Tracker\TrackerPlayer;
use App\Models\Tracker\TrackerServer;
use Storage;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;
use Laravel\Sanctum\HasApiTokens;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Translation\HasLocalePreference;
use App\Models\Pm\PmConversation;
use App\Models\Pm\PmUserSetting;
use App\Models\Pm\PmUserBlock;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property Carbon|null $last_activity_at
 * @property Carbon|null $last_login_at
 * @property Carbon|null $email_verified_at
 * @property int $id
 * @property string $name
 * @property string $email
 * @property bool $is_active
 * @property string|null $deleted_by self|admin
 * @property-read string $display_name
 * @property-read Collection $badges
 */
class User extends Authenticatable implements FilamentUser, HasLocalePreference
{
    use HasApiTokens, HasFactory, HasRoles, SoftDeletes;
    use Notifiable { notify as protected sendNotification; }

    /** Für with('user:…'): alles, was displayName braucht. */
    public const NAME_COLUMNS = 'id,name,is_active,deleted_at,deleted_by';

    protected static function booted(): void
    {
        // Löscht jemand das eigene Konto, hat DeleteUserAccount „self“ schon eingetragen
        static::deleting(function (User $user) {
            if (! $user->isForceDeleting() && $user->deleted_by === null) {
                $user->forceFill(['deleted_by' => 'admin'])->saveQuietly();
            }
        });
        static::restoring(fn (User $user) => $user->forceFill(['deleted_by' => null]));
    }

    /** Gelöscht oder gesperrt: Inhalte bleiben, Name und Profil sind nicht mehr öffentlich. */
    public function isGone(): bool
    {
        return $this->trashed() || $this->is_active === false;
    }

    /** Name für öffentliche Seiten. In der Verwaltung steht weiter der echte Name. */
    public function getDisplayNameAttribute(): string
    {
        return match (true) {
            ! $this->isGone() => (string) $this->name,
            $this->trashed() && $this->deleted_by !== 'admin' => __('messages.forum_deleted_user'),
            default => __('messages.user_blocked'),
        };
    }

    public static function label(?User $user): string
    {
        return $user->display_name ?? __('messages.forum_deleted_user');
    }

    /** Name in einer gespeicherten Benachrichtigung: so, wie das Konto heute heißt. */
    public static function actorName(array $data, string $saved): string
    {
        // Ältere Einträge kennen nur den Kommentar
        $id = $data['actor_id'] ?? (isset($data['comment_id']) ? Comment::whereKey($data['comment_id'])->value('user_id') : null);
        $user = $id ? self::withTrashed()->find($id) : null;

        return $user?->isGone() ? $user->display_name : $saved;
    }

    /** An gelöschte Konten geht keine Mail und keine Benachrichtigung mehr. */
    public function notify($instance): void
    {
        if (! $this->trashed()) {
            $this->sendNotification($instance);
        }
    }

    protected $fillable = [
        'name', 'email', 'password', 'avatar', 'discord_id',
        'discord_username', 'telegram_username', 'clan', 'favorite_games', 'bio', 'website', 'locale',
        'is_active', 'last_login_at', 'notification_preferences', 'profile_data', 'data_export_ready',
        'total_uploads', 'is_trusted_uploader', 'spam_score', 'spam_checked_at', 'spam_details',
        'birthday_day', 'birthday_month',
    ];

    protected $hidden = ['password', 'remember_token'];

    /** Sprache für E-Mails und Benachrichtigungen; ohne Angabe die der Seite. */
    public function preferredLocale(): ?string
    {
        return array_key_exists((string) $this->locale, config('languages', [])) ? $this->locale : null;
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'spam_checked_at' => 'datetime',
            'spam_details' => 'array',
            'spam_score' => 'float',
            'last_activity_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'favorite_games' => 'array',
            'notification_preferences' => 'array',
            'profile_data', 'data_export_ready' => 'array',
        ];
    }

    /**
     * Standardwerte für notification_preferences, wenn der User nichts gesetzt hat.
     * comments/downloads/ratings sind Modi: off | instant (sofort) | daily (Sammel-Mail einmal pro Tag).
     */
    public const NOTIFICATION_DEFAULTS = [
        'comments'   => 'instant',
        'downloads'  => 'instant',
        'ratings'    => 'off',
        'telegram'   => false,
        'newsletter' => false,
    ];

    /** Benachrichtigungen mit Modus off | instant | daily */
    public const NOTIFICATION_MODE_KEYS = ['comments', 'downloads', 'ratings'];

    public const NOTIFICATION_MODES = ['off', 'instant', 'daily'];

    /** @deprecated alias, siehe NOTIFICATION_MODES */
    public const DOWNLOAD_MODES = self::NOTIFICATION_MODES;

    public function notificationPreference(string $key): mixed
    {
        $prefs = $this->notification_preferences ?? [];

        return array_key_exists($key, $prefs) ? $prefs[$key] : (self::NOTIFICATION_DEFAULTS[$key] ?? false);
    }

    public function wantsNotification(string $key): bool
    {
        if (in_array($key, self::NOTIFICATION_MODE_KEYS, true)) {
            return $this->notificationMode($key) !== 'off';
        }

        return (bool) $this->notificationPreference($key);
    }

    /** Liefert off | instant | daily (alte Boolean-Werte werden übersetzt). */
    public function notificationMode(string $key): string
    {
        $value = $this->notificationPreference($key);

        if ($value === true || $value === 1 || $value === '1') {
            return 'instant';
        }
        if ($value === false || $value === 0 || $value === '0' || $value === null) {
            return 'off';
        }

        return in_array($value, self::NOTIFICATION_MODES, true) ? $value : 'instant';
    }

    /** Kanäle für eine Sofort-Benachrichtigung je nach Modus. */
    public function notificationChannels(string $key): array
    {
        return match ($this->notificationMode($key)) {
            'off'   => [],
            // Bei Tages-Zusammenfassung keine Einzel-Mail, nur Eintrag im Benachrichtigungs-Center
            'daily' => ['database'],
            default => ['mail', 'database'],
        };
    }

    public function downloadNotificationMode(): string
    {
        return $this->notificationMode('downloads');
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if ($this->isGone()) {
            return false;
        }
        if ($panel->getId() !== 'admin') {
            return true;
        }

        // Filament Shield: super admins and panel users always have access;
        // anyone holding at least one permission may enter the panel too.
        return $this->hasRole(config('filament-shield.super_admin.name'))
            || $this->hasRole(config('filament-shield.panel_user.name'))
            || $this->getAllPermissions()->isNotEmpty();
    }

    public function files(): HasMany
    {
        return $this->hasMany(File::class);
    }

    public function luaScripts(): HasMany
    {
        return $this->hasMany(LuaScript::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(Rating::class);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    /**
     * Eigene Listen mit Dateien
     *
     * @return HasMany<FileList, $this>
     */
    public function fileLists(): HasMany
    {
        return $this->hasMany(FileList::class);
    }

    public function forumPosts(): HasMany
    {
        return $this->hasMany(ForumPost::class);
    }

    /** In den letzten 10 Minuten auf der Website. */
    public function isOnline(): bool
    {
        return (bool) $this->last_activity_at?->gt(now()->subMinutes(10));
    }

    public function badges()
    {
        return $this->belongsToMany(Badge::class, 'user_badges')->withPivot('earned_at')->withTimestamps();
    }

    public function downloads(): HasMany
    {
        return $this->hasMany(Download::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function approvedFiles(): HasMany
    {
        return $this->files()->where('status', 'approved');
    }

    // --- Clan-Pages / Claim relations ---
    public function claimedPlayers(): HasMany { return $this->hasMany(TrackerPlayer::class, 'claimed_by_user_id'); }
    public function claimedServers(): HasMany { return $this->hasMany(TrackerServer::class, 'claimed_by_user_id'); }
    public function clanManagerRoles(): HasMany { return $this->hasMany(ClanManager::class); }
    public function managedClans(): BelongsToMany { return $this->belongsToMany(Clan::class, 'clan_managers')->withPivot('role')->withTimestamps(); }
    public function clanApplications(): HasMany { return $this->hasMany(ClanApplication::class, 'applicant_user_id'); }

    /** Hat heute Geburtstag (nur Tag/Monat gespeichert). 29.2. wird in Nicht-Schaltjahren am 28.2. gefeiert. */
    public function hasBirthdayToday(): bool
    {
        if (! $this->birthday_day || ! $this->birthday_month || $this->isGone()) {
            return false;
        }
        $now = now();
        if ($this->birthday_month == 2 && $this->birthday_day == 29 && ! $now->isLeapYear()) {
            return $now->month === 2 && $now->day === 28;
        }

        return $now->month === (int) $this->birthday_month && $now->day === (int) $this->birthday_day;
    }

    public function getAvatarUrlAttribute(): string
    {
        if ($this->isGone()) {
            return 'https://ui-avatars.com/api/?name=%3F&background=4b5563&color=fff';
        }
        if ($this->avatar) {
            return Storage::disk('s3')->url($this->avatar);
        }

        return 'https://ui-avatars.com/api/?name=' . urlencode($this->name) . '&background=random';
    }

    /** admin oder Shield-super_admin (der Hauptaccount hat nur super_admin). */
    public function isAdmin(): bool
    {
        return $this->hasAnyRole(['admin', config('filament-shield.super_admin.name', 'super_admin')]);
    }

    public function isModerator(): bool
    {
        return $this->isAdmin() || $this->hasRole('moderator');
    }

    // =====================================================================
    // Private Messages (PM) -- Phase 2
    // =====================================================================

    public function pmConversations(): BelongsToMany
    {
        return $this->belongsToMany(
            PmConversation::class,
            'pm_conversation_participants',
            'user_id',
            'conversation_id'
        )->withPivot(['joined_at', 'left_at', 'last_read_at', 'deleted_at', 'muted', 'is_creator']);
    }

    public function pmSettings(): HasOne
    {
        return $this->hasOne(PmUserSetting::class, 'user_id');
    }

    public function pmBlocks(): HasMany
    {
        return $this->hasMany(PmUserBlock::class, 'blocker_id');
    }

    public function pmBlockedBy(): HasMany
    {
        return $this->hasMany(PmUserBlock::class, 'blocked_id');
    }

    public function hasBlocked(int $userId): bool
    {
        return PmUserBlock::where('blocker_id', $this->id)
            ->where('blocked_id', $userId)
            ->exists();
    }

    public function isBlockedBy(int $userId): bool
    {
        return PmUserBlock::where('blocker_id', $userId)
            ->where('blocked_id', $this->id)
            ->exists();
    }

}
