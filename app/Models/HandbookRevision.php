<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ein Stand eines Handbuch-Kapitels in einer Sprache (siehe App\Support\Handbook).
 *
 * @property int $id
 * @property string $chapter
 * @property string $locale
 * @property string $kind original, edit oder reset
 * @property string $body
 * @property string $base_hash
 * @property int|null $user_id
 * @property \Carbon\Carbon|null $created_at
 * @property-read User|null $user
 */
class HandbookRevision extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['chapter', 'locale', 'kind', 'body', 'base_hash', 'user_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
