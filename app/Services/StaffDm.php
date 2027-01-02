<?php

namespace App\Services;

use App\Jobs\SendStaffDm;
use App\Models\ActivityLog;
use App\Models\BugTracker;
use App\Models\Clan;
use App\Models\ClanApplication;
use App\Models\ClanProposal;
use App\Models\Comment;
use App\Models\Demo;
use App\Models\File;
use App\Models\ForumPost;
use App\Models\LuaScript;
use App\Models\Pm\PmMessage;
use App\Models\Report;
use App\Models\Support\Message;
use App\Models\Support\Ticket;
use App\Models\Tracker\TrackerClaim;
use App\Models\Tracker\TrackerPlayerReport;
use App\Models\Tutorial;
use App\Models\User;
use App\Models\WikiArticle;
use App\Models\WikiTalkMessage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Private Discord-Nachrichten an das Team: was gemeldet wird, wer es bekommt und ab wann zusammengefasst wird.
 * Gemeldet wird nur, was über eine Webanfrage entsteht. Importe, Seeder und Befehle haben keine Route und lösen nichts aus;
 * einzige Ausnahme sind Virenfunde. Der Text steht in App\Support\StaffDmMessage, der Versand in App\Jobs\SendStaffDm.
 */
class StaffDm
{
    /** Art => Einträge, die dazu gehören. Die Reihenfolge gilt auch für die Einstellungen. */
    public const KINDS = [
        'pm' => [PmMessage::class],
        'uploads' => [File::class],
        'published' => [File::class],
        'comments' => [Comment::class, WikiTalkMessage::class],
        'forum' => [ForumPost::class],
        'demos' => [Demo::class],
        'lua' => [LuaScript::class],
        'guides' => [Tutorial::class, WikiArticle::class],
        'reports' => [Report::class, TrackerPlayerReport::class],
        'clans' => [ClanApplication::class, ClanProposal::class, TrackerClaim::class],
        'contact' => [ActivityLog::class, BugTracker\Task::class, BugTracker\Comment::class],
        'tickets' => [Ticket::class, Message::class],
        'viruses' => [File::class],
    ];

    /** Öffentlich auf der Website oder an den Empfänger selbst gerichtet: dafür reicht es, zum Team zu gehören. */
    private const PUBLIC_KINDS = ['pm', 'published', 'comments', 'forum'];

    /** Mehr als so viele einer Art in einem Zeitfenster: eine Zusammenfassung statt einzelner Nachrichten. */
    public const LIMIT = 5;

    private const WINDOW = 180;

    /** Nach einer Flut wird länger gesammelt. */
    private const LONG_WINDOW = 900;

    /** So lange gelten die Zähler: auch wenn der Worker stundenlang steht, kommt danach eine Zusammenfassung. */
    private const KEEP = 3 * 86400;

    /** @var array<string, array{Model, ?int}> In dieser Anfrage entstanden, wird nach der Antwort eingereiht */
    private array $pending = [];

    private bool $registered = false;

    public static function configured(): bool
    {
        return filled(config('support.discord.bot_token'));
    }

    // ------------------------------------------------------------ Ereignisse

    /** Neuer oder wieder wartender Eintrag. Ausgewertet wird er erst nach der Antwort an den Besucher. */
    public function capture(Model $model): void
    {
        if (! self::configured() || ! request()->route() || ($model instanceof ActivityLog && $model->action !== 'contact')) {
            return;
        }

        $this->pending[$model::class.':'.$model->getKey()] ??= [$model, auth()->id()];
        if (! $this->registered) {
            $this->registered = true;
            app()->terminating(fn () => $this->flush());
        }
    }

    /** Virenfund: kommt aus der Warteschlange oder vom nächtlichen Lauf, also ohne Webanfrage. */
    public function virus(File $file): void
    {
        if (self::configured()) {
            $this->quietly(fn () => $this->queue('viruses', $file, auth()->id()));
        }
    }

    public function flush(): void
    {
        [$pending, $this->pending] = [$this->pending, []];
        foreach ($pending as [$model, $actor]) {
            $this->quietly(function () use ($model, $actor) {
                // Frisch aus der Datenbank: manche Datei ist schon automatisch freigegeben, manches zurückgerollt
                $fresh = $model->fresh();
                if ($fresh && ($kind = self::kindOf($fresh))) {
                    $this->queue($kind, $fresh, $actor ?? self::ownerId($fresh));
                }
            });
        }
    }

    /** Zu welcher Art ein Eintrag im jetzigen Zustand gehört; null = nichts zu melden. */
    public static function kindOf(Model $m): ?string
    {
        return match (true) {
            $m instanceof File => match (true) {
                $m->status === 'pending' => 'uploads',
                $m->status === 'approved' && ! $m->reviewed_by => 'published',
                default => null,
            },
            $m instanceof PmMessage => 'pm',
            $m instanceof Comment => $m->is_approved ? 'comments' : null,
            $m instanceof WikiTalkMessage => 'comments',
            $m instanceof ForumPost => 'forum',
            $m instanceof Demo => $m->status === 'pending' ? 'demos' : null,
            $m instanceof LuaScript => $m->status === 'pending' ? 'lua' : null,
            $m instanceof Tutorial => $m->status === 'pending' ? 'guides' : null,
            $m instanceof WikiArticle => $m->status === 'pending' || $m->pendingEdits()->exists() ? 'guides' : null,
            $m instanceof Report, $m instanceof TrackerPlayerReport => $m->status === 'pending' ? 'reports' : null,
            $m instanceof ClanApplication, $m instanceof ClanProposal, $m instanceof TrackerClaim => $m->status === 'pending' ? 'clans' : null,
            $m instanceof ActivityLog => $m->action === 'contact' ? 'contact' : null,
            $m instanceof BugTracker\Task => 'contact',
            $m instanceof BugTracker\Comment => $m->is_internal ? null : 'contact',
            $m instanceof Ticket => $m->needsVerification() ? null : 'tickets',
            // Die erste Nachricht gehört zum neuen Ticket, Antworten des Teams sind nichts Neues
            $m instanceof Message => ! $m->is_internal && ! in_array($m->author_type?->value, ['staff', 'system'], true)
                && Message::where('ticket_id', $m->ticket_id)->where('id', '<', $m->id)->exists() ? 'tickets' : null,
            default => null,
        };
    }

    /** Verursacher, wenn niemand angemeldet war (Support-Bot). */
    private static function ownerId(Model $m): ?int
    {
        $id = $m->getAttributes()['user_id'] ?? null;

        return $id ? (int) $id : null;
    }

    private function queue(string $kind, Model $model, ?int $actor): void
    {
        // Private Nachrichten zählen je Unterhaltung und Absender, sonst stünden fremde mit in der Zahl
        [$window, $end] = $this->window($model instanceof PmMessage ? "{$kind}{$model->conversation_id}.{$actor}" : $kind);
        $number = $this->count($window, $actor);

        // Die ersten gehen sofort und einzeln raus. Kommt mehr, wird der Rest bis zum Ende des Zeitfensters gesammelt.
        if ($number <= self::LIMIT) {
            [$window, $end] = ["{$window}-sofort{$number}", 0];
        } else {
            $window .= '-rest';
            $this->count($window, $actor);
        }

        SendStaffDm::dispatch($kind, $model::class, (int) $model->getKey(), $actor, $window)
            ->onQueue(config('support.queue'))
            ->delay(max(0, $end - now()->timestamp) + 3);
    }

    /** Eine Meldung darf nie den Vorgang stören, der sie ausgelöst hat. Ins Log kommt nur die Art des Fehlers. */
    private function quietly(callable $do): void
    {
        try {
            $do();
        } catch (Throwable $e) {
            Log::warning('staff_dm.queue_failed', ['error' => $e::class]);
        }
    }

    // ------------------------------------------------------------ Zeitfenster

    /** @return array{string, int} Kennung und Ende des laufenden Zeitfensters */
    private function window(string $kind): array
    {
        $length = Cache::has("staff-dm:busy:{$kind}") ? self::LONG_WINDOW : self::WINDOW;
        $new = $kind.'-'.Str::ulid().'|'.(now()->timestamp + $length);
        Cache::add("staff-dm:window:{$kind}", $new, $length);
        [$id, $end] = explode('|', Cache::get("staff-dm:window:{$kind}") ?? $new);

        return [$id, (int) $end];
    }

    /** @return int die wievielte Meldung es im Zeitfenster ist */
    private function count(string $window, ?int $actor): int
    {
        foreach (array_filter(["staff-dm:count:{$window}", $actor ? "staff-dm:count:{$window}:{$actor}" : null]) as $key) {
            Cache::add($key, 0, self::KEEP);
            Cache::increment($key);
        }
        $number = (int) Cache::get("staff-dm:count:{$window}");
        if ($number > self::LIMIT) {
            Cache::put('staff-dm:busy:'.Str::before($window, '-'), 1, self::LONG_WINDOW + self::WINDOW);
        }

        return $number;
    }

    /** Ereignisse eines Zeitfensters ohne die eigenen des Empfängers. Ist der Cache leer: 0, dann geht alles einzeln raus. */
    public function countFor(string $window, int $userId): int
    {
        return (int) Cache::get("staff-dm:count:{$window}") - (int) Cache::get("staff-dm:count:{$window}:{$userId}");
    }

    // ------------------------------------------------------------ Empfänger

    /** Wer diese Meldung bekommt: nie der Verursacher selbst. */
    public function receivers(string $kind, string $class, ?int $actor): Collection
    {
        return User::query()->whereNotNull('discord_id')->where('is_active', true)
            ->whereHas('roles', fn ($q) => $q->whereIn('name', ['admin', 'moderator', config('filament-shield.super_admin.name', 'super_admin')]))
            ->get()
            ->filter(fn (User $u) => $u->id !== $actor && self::wants($u, $kind, $class))->values();
    }

    /** Wird beim Versand noch einmal gefragt: Rolle weg, Konto gesperrt oder abgewählt = keine Nachricht. */
    public static function wants(User $user, string $kind, string $class): bool
    {
        $settings = self::settings($user);

        return $user->is_active && filled($user->discord_id) && ! $settings['error']
            && in_array($kind, $settings['kinds'], true) && self::allowed($user, $kind, $class);
    }

    /** Darf der Nutzer davon erfahren? Gleiche Rechte wie für die Liste im Admin-Bereich. */
    public static function allowed(User $user, string $kind, string $class): bool
    {
        if (! $user->isModerator()) {
            return false;
        }

        return $user->isAdmin() || in_array($kind, self::PUBLIC_KINDS, true) || self::inAdmin($user, $class);
    }

    public static function inAdmin(User $user, string $class): bool
    {
        // Ohne eigene Liste im Admin-Bereich zählt das Recht des Eintrags, zu dem sie gehören
        $class = [ClanApplication::class => Clan::class, Message::class => Ticket::class, BugTracker\Comment::class => BugTracker\Task::class][$class] ?? $class;

        return $user->isAdmin() || $user->can('viewAny', $class);
    }

    /** @return list<string> Arten, die der Nutzer einschalten kann */
    public static function kindsFor(User $user): array
    {
        return array_keys(array_filter(self::KINDS, fn ($classes, $kind) => collect($classes)->contains(fn ($c) => self::allowed($user, $kind, $c)), ARRAY_FILTER_USE_BOTH));
    }

    // ------------------------------------------------------------ Einstellungen

    /** @return array{kinds: list<string>, error: ?string} */
    public static function settings(User $user): array
    {
        $s = $user->notification_preferences['discord_dm'] ?? [];

        return ['kinds' => array_values((array) ($s['kinds'] ?? [])), 'error' => $s['error'] ?? null];
    }

    /** error: closed = Nachrichten gesperrt oder kein gemeinsamer Server, account = Discord-Konto gibt es nicht; null = an */
    public static function store(User $user, array $kinds, ?string $error = null): void
    {
        $prefs = $user->notification_preferences ?? [];
        $prefs['discord_dm'] = ['kinds' => array_values($kinds), 'error' => $error];
        $user->forceFill(['notification_preferences' => $prefs])->saveQuietly();
    }
}
