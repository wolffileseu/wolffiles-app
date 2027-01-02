<?php

namespace App\Jobs;

use App\Models\Pm\PmMessage;
use App\Models\User;
use App\Services\DiscordDm;
use App\Services\StaffDm;
use App\Support\StaffDmMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Traits\Localizable;

/**
 * Eine Meldung ans Team. Ohne Empfänger verteilt der Job sich selbst, je Empfänger einmal:
 * so wiederholt ein Fehler bei einem nicht die Nachrichten der anderen.
 */
class SendStaffDm implements ShouldQueue
{
    use Localizable, Queueable;

    public const TEST = 'test';

    /** Warten auf Discord (429) zählt mit; bei Serverfehlern ist nach ATTEMPTS Schluss. */
    public int $tries = 10;

    private const ATTEMPTS = 4;

    public int $timeout = 40;

    public function __construct(
        public string $kind,
        public string $class,
        public int $id,
        public ?int $actor,
        public string $window,
        public ?int $userId = null,
    ) {}

    public static function test(User $user): void
    {
        self::dispatch(self::TEST, '', 0, null, (string) now()->getTimestampMs(), $user->id)->onQueue(config('support.queue'));
    }

    public function handle(StaffDm $dm, DiscordDm $discord): void
    {
        if (! StaffDm::configured()) {
            return;
        }
        if (! $this->userId) {
            foreach ($dm->receivers($this->kind, $this->class, $this->actor) as $user) {
                self::dispatch($this->kind, $this->class, $this->id, $this->actor, $this->window, $user->id)->onQueue($this->queue);
            }

            return;
        }

        $test = $this->kind === self::TEST;
        $user = User::find($this->userId);
        // Rechte und Wahl jetzt prüfen, nicht beim Einreihen: dazwischen können Minuten liegen
        if (! $user || ! ($test ? $user->isModerator() && $user->is_active && $user->discord_id : StaffDm::wants($user, $this->kind, $this->class))) {
            return;
        }

        $nonce = substr(sha1("{$this->kind}|{$this->class}|{$this->id}|{$this->window}|{$user->id}"), 0, 25);
        if (Cache::has("staff-dm:sent:{$nonce}")) {
            return;
        }

        // Private Nachrichten: bis zu welcher in dieser Unterhaltung schon gemeldet wurde
        if ($this->kind === 'pm') {
            $conversation = PmMessage::whereKey($this->id)->value('conversation_id');
            $last = (int) PmMessage::where('conversation_id', $conversation)->max('id');
            $told = "staff-dm:pm:{$conversation}:{$user->id}";
            if (Cache::get($told, 0) >= $this->id) {
                return;
            }
        }

        $payload = $this->withLocale($user->preferredLocale() ?? config('app.locale'), fn () => $test ? StaffDmMessage::test() : $this->payload($dm, $user));
        if (! $payload) {
            return;
        }

        [$result, $info] = $discord->send($user->discord_id, $payload, $nonce);

        if ($result === 'sent') {
            Cache::put("staff-dm:sent:{$nonce}", 1, now()->addDay());
            if ($this->kind === 'pm') {
                Cache::put($told, $last, now()->addDays(3));
            }
        }
        $user->refresh(); // Discord kann dauern: inzwischen geänderte Einstellungen nicht überschreiben

        if ($result === 'sent') {
            if ($test && StaffDm::settings($user)['error']) {
                StaffDm::store($user, StaffDm::settings($user)['kinds']); // geht wieder: Sperre aufheben
            }
        } elseif ($result === 'closed') {
            StaffDm::store($user, StaffDm::settings($user)['kinds'], $info);
            Log::info('staff_dm.switched_off', ['user' => $user->id, 'reason' => $info]);
        } elseif ($result === 'retry' && $this->attempts() < ($info === null ? self::ATTEMPTS : $this->tries)) {
            $this->release($info ?? [30, 120, 600][min($this->attempts(), 3) - 1]);
        } else {
            Log::warning('staff_dm.failed', ['user' => $user->id, 'kind' => $this->kind, 'status' => $info]);
        }
    }

    private function payload(StaffDm $dm, User $user): ?array
    {
        $count = $dm->countFor($this->window, $user->id);
        $single = fn () => StaffDmMessage::single($this->kind, $this->class, $this->id, $this->actor, $user);
        if ($this->kind !== 'pm' && $count <= StaffDm::LIMIT) {
            return $single();
        }

        // Der erste Job des Zeitfensters verschickt die Zusammenfassung, auch wenn er es mehrmals versuchen muss.
        // Bei privaten Nachrichten gilt das immer: eine Meldung je Unterhaltung mit der Zahl der ungelesenen.
        $key = "staff-dm:summary:{$this->window}:{$user->id}";
        Cache::add($key, $this->class.$this->id, now()->addDay());

        if (Cache::get($key) !== $this->class.$this->id) {
            return null;
        }

        return $this->kind === 'pm' ? $single() : StaffDmMessage::summary($this->kind, $count, $user);
    }
}
