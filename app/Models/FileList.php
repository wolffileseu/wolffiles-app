<?php

namespace App\Models;

use App\Models\Pm\PmUserBlock;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Eigene Liste eines Nutzers mit Dateien. Das Herz auf der Dateiseite (Favorite) ist davon unabhängig.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string|null $description
 * @property string $visibility
 * @property string $token
 * @property int|null $cover_file_id
 * @property \Carbon\Carbon|null $hidden_at
 * @property \Carbon\Carbon|null $updated_at
 * @property string|null $cover_url gesetzt von FileLists::covers()
 * @property int|null $items_count
 * @property-read User|null $user
 */
class FileList extends Model
{
    public const PRIVATE = 'private';

    public const LINK = 'link';

    public const PUBLIC = 'public';

    public const VISIBILITIES = [self::PRIVATE, self::LINK, self::PUBLIC];

    public const MAX_LISTS = 50;

    public const MAX_FILES = 500;

    public const MAX_NAME = 80;

    public const MAX_DESCRIPTION = 500;

    public const MAX_NOTE = 200;

    protected $fillable = ['name', 'description', 'visibility', 'cover_file_id'];

    protected $attributes = ['visibility' => self::PRIVATE];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['cover_file_id' => 'integer', 'hidden_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // Neue Adresse bei jedem Wechsel: wer den alten Link hat, kommt danach nicht mehr hinein
        static::saving(function (FileList $list) {
            if (! $list->token || $list->isDirty('visibility')) {
                $list->token = Str::lower(Str::random(32));
            }
        });
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** @return HasMany<FileListItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(FileListItem::class)->orderBy('position')->orderBy('id');
    }

    /** Darf jemand die Seite unter /lists/… sehen? Private Listen niemand, auch kein Moderator; der Besitzer hat seine eigene Seite. */
    public function visibleTo(?User $viewer): bool
    {
        if (! in_array($this->visibility, [self::LINK, self::PUBLIC], true) || ! self::ownerShows($this->user)) {
            return false;
        }

        return $viewer?->isModerator() || ($this->hidden_at === null && ! self::blocked($this->user, $viewer));
    }

    /**
     * Öffentliche Listen für die Profilseite.
     *
     * @return Collection<int, FileList>
     */
    public static function publicOf(User $owner, ?User $viewer): Collection
    {
        if (! self::ownerShows($owner)) {
            return new Collection;
        }
        $lists = self::query()->where('user_id', $owner->id)->where('visibility', self::PUBLIC)->whereNull('hidden_at')
            ->withCount('items')->latest('updated_at')->latest('id')->get();

        return $lists->isNotEmpty() && self::blocked($owner, $viewer) ? new Collection : $lists;
    }

    /** Listen von Gesperrten sind weg; wer das eigene Konto gelöscht hat, lässt sie stehen. */
    private static function ownerShows(?User $owner): bool
    {
        return $owner !== null && (! $owner->isGone() || ($owner->trashed() && $owner->deleted_by !== 'admin'));
    }

    /** Hat einer der beiden den anderen blockiert? */
    private static function blocked(User $owner, ?User $viewer): bool
    {
        return $viewer !== null && $viewer->id !== $owner->id && PmUserBlock::query()
            ->where(fn ($q) => $q->where('blocker_id', $owner->id)->where('blocked_id', $viewer->id))
            ->orWhere(fn ($q) => $q->where('blocker_id', $viewer->id)->where('blocked_id', $owner->id))->exists();
    }
}
