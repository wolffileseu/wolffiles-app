<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class SessionsPrune extends Command
{
    protected $signature = 'sessions:prune';

    protected $description = 'Abgelaufene Sitzungen löschen (statt zufällig während eines Besuchs, siehe session.lottery)';

    public function handle(): int
    {
        $gone = app('session')->driver()->getHandler()->gc((int) config('session.lifetime') * 60);
        $this->info('Abgelaufene Sitzungen gelöscht: '.(int) $gone);

        return self::SUCCESS;
    }
}
