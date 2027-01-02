<?php

namespace App\Console\Commands;

use App\Models\Comment;
use App\Models\User;
use App\Notifications\DailyDigest;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Eine Sammel-Mail pro Tag für alle User, die bei Kommentaren, Downloads oder
 * Bewertungen den Modus 'daily' gewählt haben. Eigene Aktionen zählen nicht.
 */
class SendDailyDigest extends Command
{
    protected $signature = 'notifications:daily-digest {--date= : Tag (Y-m-d), Standard: gestern} {--dry-run}';

    protected $aliases = ['notifications:download-digest'];

    protected $description = 'Tägliche Sammel-Mail (Kommentare, Downloads, Bewertungen) an Uploader senden';

    public function handle(): int
    {
        $day   = $this->option('date') ? Carbon::parse($this->option('date')) : now()->subDay();
        $from  = $day->copy()->startOfDay();
        $until = $day->copy()->endOfDay();

        // Grobfilter per LIKE (JSON-Spalte), genaue Prüfung in PHP
        $users = User::query()
            ->where('notification_preferences', 'like', '%daily%')
            ->get()
            ->filter(fn (User $u) => collect(User::NOTIFICATION_MODE_KEYS)
                ->contains(fn ($k) => $u->notificationMode($k) === 'daily'));

        if ($users->isEmpty()) {
            $this->info('Keine User mit Tages-Zusammenfassung.');
            return self::SUCCESS;
        }

        $commentsByOwner = $this->commentsByOwner($from, $until);
        $sent = 0;

        foreach ($users as $user) {
            $downloads = $user->notificationMode('downloads') === 'daily'
                ? $this->downloadsFor($user, $from, $until) : [];
            $ratings = $user->notificationMode('ratings') === 'daily'
                ? $this->ratingsFor($user, $from, $until) : [];
            $comments = $user->notificationMode('comments') === 'daily'
                ? ($commentsByOwner[$user->id] ?? []) : [];

            if (! $downloads && ! $ratings && ! $comments) {
                continue;
            }

            $this->line(sprintf('%s: %d Downloads, %d Kommentare, %d Bewertungen',
                $user->name, array_sum(array_column($downloads, 'downloads')), count($comments), count($ratings)));

            if (! $this->option('dry-run')) {
                $user->notify(new DailyDigest($from->toDateString(), $downloads, $comments, $ratings));
            }
            $sent++;
        }

        $this->info("Zusammenfassungen: {$sent}");

        return self::SUCCESS;
    }

    /** @return array<int, array{title:string,downloads:int}> */
    private function downloadsFor(User $user, Carbon $from, Carbon $until): array
    {
        return DB::table('downloads')
            ->join('files', 'files.id', '=', 'downloads.file_id')
            ->where('files.user_id', $user->id)
            ->whereBetween('downloads.created_at', [$from, $until])
            ->where(fn ($q) => $q->whereNull('downloads.user_id')->orWhere('downloads.user_id', '!=', $user->id))
            ->groupBy('files.id', 'files.title')
            ->orderByDesc(DB::raw('COUNT(*)'))
            ->get(['files.title', DB::raw('COUNT(*) as downloads')])
            ->map(fn ($r) => ['title' => $r->title, 'downloads' => (int) $r->downloads])
            ->all();
    }

    /** @return array<int, array{title:string,user:string,rating:int}> */
    private function ratingsFor(User $user, Carbon $from, Carbon $until): array
    {
        return DB::table('ratings')
            ->join('files', 'files.id', '=', 'ratings.file_id')
            ->join('users', 'users.id', '=', 'ratings.user_id')
            ->where('files.user_id', $user->id)
            ->where('ratings.user_id', '!=', $user->id)
            ->whereBetween('ratings.created_at', [$from, $until])
            ->orderBy('ratings.created_at')
            ->get(['files.title', 'ratings.user_id', 'ratings.rating'])
            ->map(fn ($r) => ['title' => $r->title, 'user' => User::label(User::withTrashed()->find($r->user_id)), 'rating' => (int) $r->rating])
            ->all();
    }

    /** @return array<int, array<int, array{title:string,user:string,body:string}>> owner_id => Kommentare */
    private function commentsByOwner(Carbon $from, Carbon $until): array
    {
        $result = [];

        Comment::query()
            ->with(['user:'.\App\Models\User::NAME_COLUMNS, 'commentable'])
            ->where('is_approved', true)
            ->whereBetween('created_at', [$from, $until])
            ->orderBy('created_at')
            ->get()
            ->each(function (Comment $c) use (&$result) {
                $ownerId = $c->commentable?->user_id ?? null;
                if (! $ownerId || $ownerId === $c->user_id) {
                    return;
                }
                $result[$ownerId][] = [
                    'title' => $c->commentable->title ?? $c->commentable->name ?? '—',
                    'user'  => $c->user?->display_name ?? '—',
                    'body'  => \Illuminate\Support\Str::limit(strip_tags($c->body), 120),
                ];
            });

        return $result;
    }
}
