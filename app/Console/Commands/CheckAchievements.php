<?php

namespace App\Console\Commands;

use App\Services\AchievementService;
use Illuminate\Console\Command;

class CheckAchievements extends Command
{
    protected $signature = 'wolffiles:achievements {--user= : Nur diesen Nutzer (ID)} {--silent-notify : Ohne Benachrichtigungen} {--dry-run : Nur anzeigen, wie viele vergeben würden}';

    protected $description = 'Check and award achievements/badges to users';

    public function handle(): int
    {
        $user = $this->option('user');
        if ($user !== null && ! ctype_digit((string) $user)) {
            $this->error('--user braucht eine ID.');

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $awarded = AchievementService::evaluate($user === null ? null : [(int) $user], ! $this->option('silent-notify'), $dry);

        foreach (collect($awarded)->flatten()->countBy('slug')->sortDesc() as $slug => $count) {
            $this->line(sprintf('%6d  %s', $count, $slug));
        }
        $this->info(sprintf($dry ? 'Dry run: %d badges for %d users, nothing saved.' : 'Done. %d badges awarded to %d users.', array_sum(array_map('count', $awarded)), count($awarded)));

        return self::SUCCESS;
    }
}
