<?php

namespace App\Observers;

use App\Jobs\CheckUserBadges;
use App\Models\Comment;
use App\Models\Demo;
use App\Models\File;
use App\Models\ForumPost;
use App\Models\LuaScript;
use App\Models\Rating;
use App\Models\Reaction;
use App\Models\Tracker\TrackerClaim;
use App\Models\Tutorial;
use App\Models\User;
use App\Models\WikiArticle;
use App\Models\WikiRevision;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Wer etwas getan hat, das für ein Abzeichen zählt, wird kurz danach geprüft; angemeldet im AppServiceProvider. */
class BadgeObserver
{
    /** Einträge => Spalten, deren Änderung zählt. Neue Einträge zählen immer; Downloads prüft der nächtliche Lauf. */
    public const WATCHED = [
        File::class => ['status'],
        Demo::class => ['status'],
        LuaScript::class => ['status'],
        Tutorial::class => ['status'],
        WikiArticle::class => ['status'],
        WikiRevision::class => [],
        Comment::class => ['is_approved'],
        Rating::class => ['rating'],
        ForumPost::class => [],
        Reaction::class => [],
        TrackerClaim::class => ['status'],
        User::class => ['avatar', 'bio'],
    ];

    public function saved(Model $model): void
    {
        $columns = self::WATCHED[$model::class] ?? null;
        // Ein neues Konto hat noch nichts getan
        $new = $model->wasRecentlyCreated && ! $model instanceof User;
        if ($columns === null || ! ($new || ($columns && $model->wasChanged($columns)))) {
            return;
        }
        try {
            $ids = match (true) {
                $model instanceof User => [$model->id],
                $model instanceof Reaction => [$model->reactable()->value('user_id')],
                $model instanceof Rating => [$model->user_id, $model->file()->value('user_id')],
                // Noch nicht freigegeben: zählt nicht, also nichts zu prüfen
                in_array('status', $columns, true) && ! in_array($model->getAttribute('status'), ['approved', 'published'], true) => [],
                // Freigegeben zählt der Artikel für alle, die daran geschrieben haben
                $model instanceof WikiArticle => [$model->user_id, ...$model->revisions()->distinct()->pluck('user_id')],
                default => [$model->getAttribute('user_id')],
            };
            array_map([CheckUserBadges::class, 'soon'], array_unique($ids));
        } catch (Throwable $e) {
            Log::warning('badges.observer_failed', ['model' => $model::class, 'error' => $e->getMessage()]);
        }
    }
}
