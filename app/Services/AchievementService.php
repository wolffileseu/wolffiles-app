<?php

namespace App\Services;

use App\Models\Badge;
use App\Models\Comment;
use App\Models\File;
use App\Models\Post;
use App\Models\Reaction;
use App\Models\User;
use App\Notifications\BadgeEarned;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Abzeichen: Liste, Zählung und Vergabe. Was es gibt, steht in der Tabelle badges; ausgewertet wird allein
 * nach criteria_type und criteria_value, also auch für Abzeichen aus dem Admin-Bereich.
 * Vergebene Abzeichen nimmt hier nichts wieder weg, auch wenn eine Zahl später sinkt.
 */
class AchievementService
{
    /** Mitgelieferte Abzeichen: Slug => Name, Beschreibung, Gruppe, criteria_type, criteria_value, Stufe (1 Bronze bis 5 Diamant). */
    public const BADGES = [
        'first-upload' => ['First Upload', 'Uploaded your first file', 'uploads', 'uploads_count', 1, 1],
        'contributor' => ['Contributor', '10 approved uploads', 'uploads', 'uploads_count', 10, 1],
        'top-contributor' => ['Top Contributor', '50 approved uploads', 'uploads', 'uploads_count', 50, 2],
        'legend' => ['Legend', '100 approved uploads', 'uploads', 'uploads_count', 100, 3],
        'archivist' => ['Archivist', '500 approved uploads', 'uploads', 'uploads_count', 500, 4],
        'keeper' => ['Keeper', '1000 approved uploads', 'uploads', 'uploads_count', 1000, 5],
        'rising-file' => ['Rising File', 'A file reached 100 downloads', 'hit', 'file_downloads', 100, 1],
        'crowd-pleaser' => ['Crowd Pleaser', 'A file reached 500 downloads', 'hit', 'file_downloads', 500, 2],
        'popular' => ['Popular', 'A file reached 1000 downloads', 'hit', 'file_downloads', 1000, 3],
        'viral-file' => ['Viral File', 'A file reached 5000 downloads', 'hit', 'file_downloads', 5000, 4],
        'supply-line' => ['Supply Line', '1000 downloads on all files together', 'downloads', 'downloads_sum', 1000, 1],
        'supply-depot' => ['Supply Depot', '10000 downloads on all files together', 'downloads', 'downloads_sum', 10000, 2],
        'quartermaster' => ['Quartermaster', '100000 downloads on all files together', 'downloads', 'downloads_sum', 100000, 4],
        'war-machine' => ['War Machine', '1000000 downloads on all files together', 'downloads', 'downloads_sum', 1000000, 5],
        'five-star' => ['Five Star', 'A file rated 4.5 or better by at least 5 others', 'quality', 'top_rated', 1, 3],
        'first-comment' => ['First Comment', 'Wrote the first comment', 'comments', 'comments_count', 1, 1],
        'talkative' => ['Talkative', 'Wrote 10 comments', 'comments', 'comments_count', 10, 1],
        'storyteller' => ['Storyteller', 'Wrote 50 comments', 'comments', 'comments_count', 50, 2],
        'chatterbox' => ['Chatterbox', 'Wrote 100 comments', 'comments', 'comments_count', 100, 3],
        'first-rating' => ['First Rating', 'Rated a file of someone else', 'ratings', 'ratings_count', 1, 1],
        'critic' => ['Critic', 'Rated 10 files of others', 'ratings', 'ratings_count', 10, 2],
        'chief-critic' => ['Chief Critic', 'Rated 50 files of others', 'ratings', 'ratings_count', 50, 3],
        'first-post' => ['First Post', 'Wrote the first forum post', 'forum', 'forum_posts', 1, 1],
        'regular' => ['Regular', 'Wrote 10 forum posts', 'forum', 'forum_posts', 10, 2],
        'forum-veteran' => ['Forum Veteran', 'Wrote 100 forum posts', 'forum', 'forum_posts', 100, 4],
        'appreciated' => ['Appreciated', 'Received 10 reactions from others', 'reactions', 'reactions_received', 10, 2],
        'beloved' => ['Beloved', 'Received 100 reactions from others', 'reactions', 'reactions_received', 100, 4],
        'cameraman' => ['Cameraman', 'Shared the first demo', 'demos', 'demos_count', 1, 1],
        'director' => ['Director', 'Shared 10 demos', 'demos', 'demos_count', 10, 3],
        'scripter' => ['Scripter', 'Shared the first Lua script', 'lua', 'lua_count', 1, 1],
        'script-master' => ['Script Master', 'Shared 5 Lua scripts', 'lua', 'lua_count', 5, 3],
        'instructor' => ['Instructor', 'Published a tutorial', 'tutorials', 'tutorials_count', 1, 2],
        'wiki-editor' => ['Wiki Editor', 'Edited the wiki', 'wiki', 'wiki_edits', 1, 1],
        'historian' => ['Historian', 'Edited the wiki 50 times', 'wiki', 'wiki_edits', 50, 3],
        'identified' => ['Identified', 'Claimed a tracker player', 'tracker', 'player_claimed', 1, 1],
        'all-set' => ['All Set', 'Filled in avatar and bio', 'profile', 'profile_complete', 1, 1],
        'one-year' => ['One Year', 'Active member for 1 year', 'membership', 'member_years', 1, 1],
        'veteran' => ['Veteran', 'Active member for 3 years', 'membership', 'member_years', 3, 3],
        'old-guard' => ['Old Guard', 'Active member for 5 years', 'membership', 'member_years', 5, 5],
        'pioneer' => ['Pioneer', 'One of the first 100 members', 'special', 'early_member', 1, 4],
        'secret-agent' => ['Secret Agent', 'Found the hidden game', 'special', 'easter_egg', 1, 4],
    ];

    /** criteria_type => Bezeichnung im Admin-Bereich. Die letzten beiden werden nie automatisch vergeben. */
    public const TYPES = [
        'uploads_count' => 'Approved uploads',
        'file_downloads' => 'Downloads of the best file',
        'downloads_sum' => 'Downloads of all files together',
        'top_rated' => 'Files rated 4.5+ by at least 5 others',
        'comments_count' => 'Comments written',
        'ratings_count' => 'Ratings given to files of others',
        'forum_posts' => 'Forum posts written',
        'reactions_received' => 'Reactions received from others',
        'demos_count' => 'Approved demos',
        'lua_count' => 'Approved Lua scripts',
        'tutorials_count' => 'Published tutorials',
        'wiki_edits' => 'Wiki edits',
        'player_claimed' => 'Claimed tracker players',
        'profile_complete' => 'Avatar and bio filled in (1 = yes)',
        'member_years' => 'Years as an active member',
        'early_member' => 'One of the first 100 accounts (1 = yes)',
        'easter_egg' => 'Easter egg (awarded by the game)',
        'manual' => 'Manual Assignment',
    ];

    private const NOT_AUTOMATIC = ['easter_egg', 'manual'];

    private const COLORS = [1 => '#CD7F32', 2 => '#C0C0C0', 3 => '#FFD700', 4 => '#7DD3FC', 5 => '#A78BFA'];

    /**
     * Diese Slugs vergab der alte Code nach anderen Regeln („veteran“ ab einem Jahr, auch für tote Konten).
     * Die Migration parkt sie darum mit Vorsilbe; badges() gibt ihnen den richtigen Slug, sobald der neue Code läuft.
     * Rollt der Deploy zurück, findet der alte Code sie nicht. Später von Hand zurück: siehe Migration rework_badges.
     */
    public const PARKED = 'new:';

    public const PARKED_SLUGS = ['first-comment', 'chatterbox', 'viral-file', 'five-star', 'veteran'];

    // ------------------------------------------------------------ Liste

    /** Fehlende Abzeichen anlegen, die alten einordnen. Beliebig oft aufrufbar: von Hand Geändertes bleibt. */
    public static function install(bool $park = false): void
    {
        $existing = DB::table('badges')->get()->keyBy(fn ($b) => str_replace(self::PARKED, '', $b->slug));
        $order = 0;
        foreach (self::BADGES as $slug => [$name, $description, $group, $type, $value, $tier]) {
            $order++;
            $rules = ['group' => $group, 'tier' => $tier, 'is_secret' => $type === 'easter_egg', 'criteria_type' => $type, 'criteria_value' => $value];
            $old = $existing->get($slug);
            if (! $old) {
                DB::table('badges')->insert($rules + [
                    'name' => $name, 'slug' => ($park && in_array($slug, self::PARKED_SLUGS, true) ? self::PARKED : '').$slug, 'description' => $description,
                    'color' => self::COLORS[$tier], 'is_active' => true, 'sort_order' => $order, 'created_at' => now(), 'updated_at' => now(),
                ]);
            } elseif ($old->group === 'special' && (int) $old->tier === 1 && ! $old->is_secret) { // noch auf den Vorgaben der neuen Spalten
                DB::table('badges')->where('id', $old->id)->update($rules);
            }
        }
    }

    /** Aktive Abzeichen, das leichteste zuerst. */
    public static function badges(): Collection
    {
        $all = Badge::orderBy('criteria_value')->orderBy('sort_order')->orderBy('id')->get();
        foreach ($all->filter(fn (Badge $b) => str_starts_with($b->slug, self::PARKED)) as $badge) {
            $slug = substr($badge->slug, strlen(self::PARKED));
            if ($all->contains('slug', $slug)) {
                continue; // ein eigenes Abzeichen heißt schon so: bleibt geparkt, gilt aber trotzdem
            }
            try {
                $badge->forceFill(['slug' => $slug])->saveQuietly();
            } catch (Throwable $e) {
                $badge->slug = $badge->getOriginal('slug');
                Log::warning('badges.unpark_failed', ['slug' => $slug, 'error' => $e->getMessage()]);
            }
        }

        return $all->where('is_active', true)->values();
    }

    /** @return list<string> Gruppen in der Reihenfolge der Anzeige */
    public static function groups(): array
    {
        return array_values(array_unique(array_column(self::BADGES, 2)));
    }

    // ------------------------------------------------------------ Zahlen

    /** @return array<string, int> criteria_type => Stand des Nutzers */
    public static function statsFor(User $user): array
    {
        $types = array_keys(self::TYPES);

        return array_map(fn ($values) => (int) ($values[$user->id] ?? 0), self::values($types, collect([$user]), [$user->id]));
    }

    /**
     * Stand je Art und Nutzer, eine Abfrage je Art, egal für wie viele Nutzer.
     *
     * @return array<string, array<int, int>> criteria_type => [user_id => Zahl]
     */
    private static function values(array $types, Collection $users, ?array $ids): array
    {
        $out = [];
        foreach ($types as $type) {
            $out[$type] = match ($type) {
                'file_downloads', 'downloads_sum' => self::own('files', $ids)->where('x.status', 'approved')->whereNull('x.deleted_at')->groupBy('x.user_id')
                    ->selectRaw('x.user_id, '.($type === 'downloads_sum' ? 'SUM' : 'MAX').'(x.download_count) as total')->pluck('total', 'user_id')->all(),
                // Schnitt ab 4,5: ganzzahlig gerechnet, damit nichts gerundet wird
                'top_rated' => DB::query()->fromSub(self::own('files', $ids)->where('x.status', 'approved')->whereNull('x.deleted_at')
                    ->join('ratings as r', fn ($j) => $j->on('r.file_id', '=', 'x.id')->on('r.user_id', '<>', 'x.user_id'))
                    ->groupBy('x.id', 'x.user_id')->havingRaw('COUNT(*) >= 5 AND SUM(r.rating) * 2 >= COUNT(*) * 9')->select('x.id', 'x.user_id'), 's')
                    ->groupBy('user_id')->selectRaw('user_id, COUNT(*) as total')->pluck('total', 'user_id')->all(),
                'profile_complete' => $users->mapWithKeys(fn ($u) => [$u->id => (int) (filled($u->avatar) && filled($u->bio))])->all(),
                'member_years' => $users->mapWithKeys(fn ($u) => [$u->id => self::years($u)])->all(),
                'early_member' => self::early($users),
                default => ($source = self::source($type, $ids))
                    ? DB::query()->fromSub($source, 's')->groupBy('user_id')->selectRaw('user_id, COUNT(*) as total')->pluck('total', 'user_id')->all() : [],
            };
        }

        return $out;
    }

    /** Alles, was einzeln gezählt wird: eine Zeile je Eintrag mit user_id und done_at. Nur Freigegebenes, nichts Gelöschtes. */
    private static function source(string $type, ?array $ids): ?Builder
    {
        $own = fn (string $table, string $date = 'x.created_at') => self::own($table, $ids)->selectRaw("x.user_id, {$date} as done_at");
        $published = 'COALESCE(x.published_at, x.created_at)';

        return match ($type) {
            'uploads_count' => $own('files', $published)->where('x.status', 'approved')->whereNull('x.deleted_at'),
            'demos_count' => $own('demos', $published)->where('x.status', 'approved')->whereNull('x.deleted_at'),
            'lua_count' => $own('lua_scripts', $published)->where('x.status', 'approved')->whereNull('x.deleted_at'),
            'tutorials_count' => $own('tutorials', $published)->where('x.status', 'published')->whereNotNull('x.published_at')->whereNull('x.deleted_at'),
            'comments_count' => $own('comments')->where('x.is_approved', true)->whereNull('x.deleted_at'),
            'forum_posts' => $own('forum_posts')->whereNull('x.deleted_at'),
            'ratings_count' => $own('ratings')->join('files as f', 'f.id', '=', 'x.file_id')->where('f.status', 'approved')->whereNull('f.deleted_at')
                ->where(fn ($q) => $q->whereNull('f.user_id')->orWhereColumn('f.user_id', '<>', 'x.user_id')),
            // Ändert sich der Titel, schreiben Controller und WikiArticleObserver je eine Version: dieselbe Sekunde zählt einmal
            'wiki_edits' => $own('wiki_revisions')->join('wiki_articles as a', 'a.id', '=', 'x.wiki_article_id')->where('a.status', 'published')->whereNull('a.deleted_at')
                ->groupBy('x.wiki_article_id', 'x.user_id', 'x.created_at'),
            'player_claimed' => self::own('tracker_players', $ids, 'claimed_by_user_id')->selectRaw('x.claimed_by_user_id as user_id, (SELECT MAX(c.reviewed_at) FROM tracker_claims c '
                ."WHERE c.claimable_type = 'player' AND c.claimable_id = x.id AND c.user_id = x.claimed_by_user_id AND c.status = 'approved') as done_at"),
            'reactions_received' => collect(Reaction::REACTABLES)->map(fn (string $class) => self::own((new $class)->getTable(), $ids)
                ->join('reactions as r', fn ($j) => $j->on('r.reactable_id', '=', 'x.id')->on('r.user_id', '<>', 'x.user_id')->where('r.reactable_type', $class))
                ->when(in_array(SoftDeletes::class, class_uses_recursive($class), true), fn ($q) => $q->whereNull('x.deleted_at'))
                ->when([File::class => ['x.status', 'approved'], Comment::class => ['x.is_approved', true], Post::class => ['x.is_published', true]][$class] ?? null, fn ($q, $w) => $q->where(...$w))
                ->selectRaw('x.user_id, r.created_at as done_at'))->reduce(fn (?Builder $all, Builder $q) => $all ? $all->unionAll($q) : $q),
            default => null,
        };
    }

    /** Zeilen einer Tabelle mit Besitzer, auf Wunsch nur die bestimmter Nutzer. */
    private static function own(string $table, ?array $ids, string $column = 'user_id'): Builder
    {
        return DB::table("{$table} as x")->whereNotNull("x.{$column}")->when($ids !== null, fn ($q) => $q->whereIn("x.{$column}", $ids));
    }

    /** Volle Jahre von der Anmeldung bis zum letzten Lebenszeichen: tote Konten altern nicht weiter. */
    private static function years(User $user): int
    {
        $last = max($user->last_activity_at, $user->last_login_at);

        return $last && $user->created_at ? max(0, (int) $user->created_at->diffInYears(min($last, now()))) : 0;
    }

    /** Die ersten 100 Konten nach ID, gelöschte zählen mit; nur wer wirklich einmal da war. */
    private static function early(Collection $users): array
    {
        $last = (int) DB::table('users')->orderBy('id')->limit(100)->pluck('id')->max();

        return $users->mapWithKeys(fn ($u) => [$u->id => (int) ($u->id <= $last && ($u->last_activity_at || $u->last_login_at))])->all();
    }

    // ------------------------------------------------------------ Vergabe

    /** @return Badge[] neu vergebene Abzeichen */
    public static function checkAll(User $user, bool $notify = true): array
    {
        $awarded = self::evaluate([$user->id], $notify)[$user->id] ?? [];
        $awarded && $user->unsetRelation('badges');

        return $awarded;
    }

    /**
     * Prüft alle oder die angegebenen Nutzer und vergibt, was fehlt. Wer mehreres auf einmal bekommt, erfährt es in einer Benachrichtigung.
     *
     * @return array<int, Badge[]> user_id => neu vergeben (bei $dryRun: würde vergeben)
     */
    public static function evaluate(?array $ids = null, bool $notify = true, bool $dryRun = false): array
    {
        $badges = self::badges()->whereNotIn('criteria_type', self::NOT_AUTOMATIC)->whereIn('criteria_type', array_keys(self::TYPES));
        $users = User::query()->where('is_active', true)->when($ids !== null, fn ($q) => $q->whereKey($ids))
            ->get(['id', 'name', 'locale', 'avatar', 'bio', 'created_at', 'last_login_at', 'last_activity_at'])->keyBy('id');
        $has = DB::table('user_badges')->when($ids !== null, fn ($q) => $q->whereIn('user_id', $ids))->get(['user_id', 'badge_id'])
            ->mapWithKeys(fn ($r) => ["{$r->user_id}:{$r->badge_id}" => true]);
        $values = self::values($badges->pluck('criteria_type')->unique()->all(), $users, $ids);

        $new = [];
        foreach ($badges as $badge) {
            foreach ($values[$badge->criteria_type] as $userId => $value) {
                if ($value >= self::target($badge) && $users->has($userId) && ! $has->has("{$userId}:{$badge->id}")) {
                    $new[] = [$users[$userId], $badge];
                }
            }
        }
        if (! $dryRun) {
            $new = self::store($new, $ids);
        }

        $awarded = [];
        foreach ($new as [$user, $badge]) {
            $awarded[$user->id][] = $badge;
        }
        if ($notify && ! $dryRun) {
            foreach ($awarded as $userId => $list) {
                self::notify($users[$userId], $list);
            }
        }

        return $awarded;
    }

    /** Einzelnes Abzeichen vergeben; null, wenn es fehlt, abgeschaltet ist, der Nutzer gesperrt ist oder es schon hat. */
    public static function award(User $user, string $slug, bool $notify = true): ?Badge
    {
        $badge = self::badges()->firstWhere('slug', $slug);
        if (! $badge || ! $user->is_active || $user->trashed() || ! DB::table('user_badges')->insertOrIgnore(self::row($user, $badge, now()))) {
            return null;
        }
        $user->unsetRelation('badges');
        if ($notify) {
            self::notify($user, [$badge]);
        }

        return $badge;
    }

    /** Speichert und liefert, was wirklich neu war: ein anderer Lauf kann schneller gewesen sein. */
    private static function store(array $new, ?array $ids): array
    {
        $dates = self::dates($new, $ids);
        $stored = [];
        foreach (array_chunk($new, 500) as $chunk) {
            $rows = array_map(fn ($n) => self::row($n[0], $n[1], $dates[$n[1]->criteria_type.':'.self::target($n[1]).':'.$n[0]->id] ?? now()), $chunk);
            try {
                DB::table('user_badges')->insert($rows); // alle oder keine
                array_push($stored, ...$chunk);
            } catch (QueryException) {
                // Etwas davon gibt es schon: Zeile für Zeile, nur so steht fest, welche neu war
                array_push($stored, ...array_filter($chunk, fn ($i) => DB::table('user_badges')->insertOrIgnore($rows[$i]) > 0, ARRAY_FILTER_USE_KEY));
            }
        }

        return $stored;
    }

    /**
     * Wann das Ziel erreicht war, soweit es sich einfach feststellen lässt (Datum des 10. Uploads); eine Abfrage je Art.
     *
     * @return array<string, mixed> "criteria_type:Ziel:user_id" => Datum
     */
    private static function dates(array $new, ?array $ids): array
    {
        $dates = [];
        foreach (collect($new)->groupBy(fn ($n) => $n[1]->criteria_type) as $type => $group) {
            if ($source = self::source($type, $ids)) {
                $numbered = DB::query()->fromSub($source, 's')->selectRaw('user_id, done_at, ROW_NUMBER() OVER (PARTITION BY user_id ORDER BY done_at) as nr');
                foreach (DB::query()->fromSub($numbered, 'n')->whereIn('nr', $group->map(fn ($n) => self::target($n[1]))->unique()->values())->get() as $row) {
                    $dates["{$type}:{$row->nr}:{$row->user_id}"] = $row->done_at;
                }
            } elseif (in_array($type, ['member_years', 'early_member'], true)) {
                foreach ($group as [$user, $badge]) {
                    $dates[$type.':'.self::target($badge).':'.$user->id] = $user->created_at?->copy()->addYears($type === 'member_years' ? self::target($badge) : 0);
                }
            }
        }

        return $dates;
    }

    private static function row(User $user, Badge $badge, mixed $date): array
    {
        // Übernommene Dateien sind oft älter als das Konto: nie vor der Anmeldung, nie in der Zukunft
        $date = Carbon::parse($date);
        $date = $user->created_at && $date->lt($user->created_at) ? $user->created_at : $date;

        return ['user_id' => $user->id, 'badge_id' => $badge->id, 'earned_at' => min($date, now())->format('Y-m-d H:i:s'), 'created_at' => now(), 'updated_at' => now()];
    }

    /** 0 im Admin-Bereich hieße: jeder bekommt es. Es zählt mindestens eins. */
    private static function target(Badge $badge): int
    {
        return max(1, $badge->criteria_value);
    }

    /** @param Badge[] $badges */
    private static function notify(User $user, array $badges): void
    {
        try {
            $user->notify(new BadgeEarned($badges));
        } catch (Throwable $e) {
            Log::warning('badges.notify_failed', ['user' => $user->id, 'error' => $e->getMessage()]);
        }
    }

    // ------------------------------------------------------------ Anzeige

    /** Je Gruppe nur das höchste verdiente Abzeichen, die wertvollsten zuerst. Ohne Abfrage, wenn badges geladen ist. */
    public static function showcase(User $user): Collection
    {
        return collect($user->badges)->sortBy([['tier', 'desc'], ['criteria_value', 'desc'], ['sort_order', 'asc']])->unique('group')->values();
    }

    /**
     * Alle aktiven Abzeichen nach Gruppen, mit dem Stand des Nutzers.
     *
     * @return array<string, list<array{badge: Badge, earned_at: ?Carbon, value: int, target: int, percent: int, holders: int, share: float}>>
     */
    public static function overview(?User $user): array
    {
        $stats = $user ? self::statsFor($user) : [];
        $earned = $user ? DB::table('user_badges')->where('user_id', $user->id)->pluck('earned_at', 'badge_id') : collect();
        $members = User::where('is_active', true)->count();
        $holders = DB::table('user_badges as b')->join('users as u', 'u.id', '=', 'b.user_id')->where('u.is_active', true)->whereNull('u.deleted_at')
            ->groupBy('b.badge_id')->selectRaw('b.badge_id, COUNT(*) as total')->pluck('total', 'badge_id');

        $groups = array_fill_keys(self::groups(), []);
        foreach (self::badges() as $badge) {
            $target = self::target($badge);
            $has = $earned->has($badge->id);
            $value = in_array($badge->criteria_type, self::NOT_AUTOMATIC, true) ? ($has ? $target : 0) : $stats[$badge->criteria_type] ?? 0;
            $count = (int) ($holders[$badge->id] ?? 0);
            $groups[$badge->group][] = [
                'badge' => $badge,
                'earned_at' => $has ? Carbon::parse($earned[$badge->id]) : null,
                'value' => $value,
                'target' => $target,
                'percent' => $has ? 100 : min(100, intdiv($value * 100, $target)),
                'holders' => $count,
                'share' => $members ? round($count * 100 / $members, 1) : 0.0,
            ];
        }

        return array_filter($groups);
    }
}
