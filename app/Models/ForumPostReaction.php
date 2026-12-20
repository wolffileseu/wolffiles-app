<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ForumPostReaction extends Model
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

    protected $fillable = ['forum_post_id', 'user_id', 'reaction'];

    public function post(): BelongsTo
    {
        return $this->belongsTo(ForumPost::class, 'forum_post_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
