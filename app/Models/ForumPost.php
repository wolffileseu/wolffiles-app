<?php

namespace App\Models;

use App\Models\Concerns\HasReactions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ForumPost extends Model
{
    use HasReactions, SoftDeletes;

    /** Beiträge je Seite im Thema */
    public const PER_PAGE = 15;

    protected $fillable = [
        'forum_thread_id', 'user_id', 'body',
        'is_solution', 'edited_at', 'edited_by',
    ];

    protected $casts = [
        'is_solution' => 'boolean',
        'edited_at' => 'datetime',
    ];

    public function thread(): BelongsTo
    {
        return $this->belongsTo(ForumThread::class, 'forum_thread_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by')->withTrashed();
    }

    /** Adresse des Beitrags, auch wenn er nicht auf der ersten Seite steht. */
    public function url(): string
    {
        $before = $this->created_at ? $this->thread->posts()->where('created_at', '<', $this->created_at)->count() : 0;
        $page = intdiv($before, self::PER_PAGE) + 1;

        return route('forum.thread', array_filter([$this->thread->category, $this->thread, 'page' => $page > 1 ? $page : null])).'#post-'.$this->id;
    }

    public function getIsFirstPostAttribute(): bool
    {
        return $this->id === $this->thread->posts()->min('id');
    }

    // Kann dieser User den Post bearbeiten?
    public function canEdit($user): bool
    {
        if (!$user) return false;
        if ($user->isModerator()) return true;
        return $user->id === $this->user_id;
    }

    // Kann dieser User den Post löschen?
    public function canDelete($user): bool
    {
        if (!$user) return false;
        if ($user->isModerator()) return true;
        return $user->id === $this->user_id;
    }

    // Kann dieser User den Thread moderieren (pinnen/sperren)?
    public static function canModerate($user): bool
    {
        if (!$user) return false;
        return $user->isModerator();
    }

    protected static function booted(): void
    {
        static::created(function (ForumPost $post) {
            $post->thread->refreshPostsCount();
            $post->thread->refreshLastPost();
        });

        static::deleted(function (ForumPost $post) {
            $post->thread->refreshPostsCount();
            $post->thread->refreshLastPost();
        });
    }
}
