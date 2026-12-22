<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Spam\StopForumSpam;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Prüft Benutzerprofile gegen stopforumspam.com und speichert die Spam-Konfidenz
 * (users.spam_score). Im Admin: Benutzer → Filter „Spam-Verdacht“.
 * Gesendet werden nur IP, MD5-Hash der E-Mail und Benutzername.
 */
class UsersSpamCheck extends Command
{
    protected $signature = 'users:spam-check
        {--all : Auch bereits geprüfte Profile neu prüfen}
        {--limit=0 : Höchstens so viele Profile prüfen (0 = alle)}
        {--dry-run : Nur anzeigen, nichts speichern}';

    protected $description = 'Benutzerprofile mit stopforumspam.com auf Spam prüfen';

    public function handle(StopForumSpam $sfs): int
    {
        $q = User::query()->orderBy('id');
        if (! $this->option('all')) {
            $q->whereNull('spam_checked_at');
        }
        if ($limit = (int) $this->option('limit')) {
            $q->limit($limit);
        }
        $users = $q->get(['id', 'name', 'email', 'spam_score']);

        if ($users->isEmpty()) {
            $this->info('Nichts zu prüfen.');

            return self::SUCCESS;
        }

        // Registrierungs-IP aus dem Activity-Log, sonst die letzte bekannte IP
        $ips = DB::table('activity_logs')
            ->whereIn('user_id', $users->pluck('id'))
            ->whereNotNull('ip_address')
            ->orderBy('id')
            ->get(['user_id', 'action', 'ip_address'])
            ->groupBy('user_id')
            ->map(fn ($rows) => ($rows->firstWhere('action', 'register') ?? $rows->last())->ip_address);

        $this->info("Prüfe {$users->count()} Profile …");
        $bar = $this->output->createProgressBar($users->count());
        $hits = 0;
        $failed = 0;
        $threshold = StopForumSpam::threshold();

        foreach ($users->chunk(15) as $chunk) {
            $items = $chunk->values()->map(fn (User $u) => [
                'ip' => $ips[$u->id] ?? null,
                'email' => $u->email,
                'username' => $u->name,
            ])->all();

            $results = $sfs->batch($items);

            foreach ($chunk->values() as $i => $user) {
                $bar->advance();
                $res = $results[$i] ?? null;
                if ($res === null) {
                    $failed++;

                    continue;
                }
                if ($res['score'] >= $threshold) {
                    $hits++;
                }
                if (! $this->option('dry-run')) {
                    $user->forceFill([
                        'spam_score' => $res['score'],
                        'spam_checked_at' => now(),
                        'spam_details' => $res,
                    ])->saveQuietly();
                }
            }

            usleep(1_100_000); // freundlich zum kostenlosen Dienst bleiben
        }

        $bar->finish();
        $this->newLine(2);
        $this->table(['Geprüft', "Spam-Verdacht (≥ {$threshold} %)", 'Nicht erreichbar'], [[$users->count() - $failed, $hits, $failed]]);

        return self::SUCCESS;
    }
}
