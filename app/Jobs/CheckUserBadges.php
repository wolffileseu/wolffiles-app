<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\AchievementService;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Prüft kurz nach einer Aktion die Abzeichen eines Nutzers. Je Nutzer wartet höchstens ein Job; was verloren geht, holt der nächtliche Lauf nach. */
class CheckUserBadges implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 60;

    public int $uniqueFor = 600;

    public function __construct(public int $userId) {}

    public function uniqueId(): string
    {
        return (string) $this->userId;
    }

    /** Reiht die Prüfung ein, sobald alles gespeichert ist. Stört nie den Vorgang, der sie ausgelöst hat. */
    public static function soon(int|string|null $userId): void
    {
        if (! $userId) {
            return;
        }
        try {
            DB::afterCommit(function () use ($userId) {
                try {
                    self::dispatch((int) $userId)->onQueue(config('support.queue'))->delay(20);
                } catch (Throwable $e) {
                    Log::warning('badges.queue_failed', ['user' => $userId, 'error' => $e->getMessage()]);
                }
            });
        } catch (Throwable $e) {
            Log::warning('badges.queue_failed', ['user' => $userId, 'error' => $e->getMessage()]);
        }
    }

    public function handle(): void
    {
        if ($user = User::find($this->userId)) {
            AchievementService::checkAll($user);
        }
    }
}
