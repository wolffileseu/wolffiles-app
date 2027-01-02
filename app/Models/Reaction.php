<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Reaction extends Model
{
    /** Erlaubte Reaktionen: Schlüssel (DB) => Emoji. Reihenfolge = Anzeige-Reihenfolge. */
    public const TYPES = [
        'like' => '👍',
        'love' => '❤️',
        'starstruck' => '😍',
        'haha' => '😂',
        'wow' => '😮',
        'sad' => '😢',
        'fire' => '🔥',
        'hundred' => '💯',
    ];

    /** URL-Kürzel => Modell, für die Route /react/{type}/{id}. */
    public const REACTABLES = [
        'forum-post' => ForumPost::class,
        'post' => Post::class,
        'comment' => Comment::class,
        'file' => File::class,
    ];

    protected $fillable = ['reactable_type', 'reactable_id', 'user_id', 'reaction'];

    public function reactable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public static function slugFor(Model $model): string
    {
        return array_search($model::class, self::REACTABLES, true)
            ?: throw new \InvalidArgumentException('Nicht reagierbar: ' . $model::class);
    }
}
