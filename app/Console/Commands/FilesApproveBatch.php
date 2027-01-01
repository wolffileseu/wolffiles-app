<?php

namespace App\Console\Commands;

use App\Models\File;
use App\Services\TelegramNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Gibt viele wartende Dateien auf einmal frei, ohne Discord- und Social-Media-Beitrag je Datei.
 * Abzeichen, Wegpunkt-Scan und Suchindex laufen wie bei einer normalen Freigabe (FileObserver).
 * Freigegeben wird nur, was fertig geprüft und virenfrei ist; der Rest wird genannt und bleibt „pending“.
 */
class FilesApproveBatch extends Command
{
    protected $signature = 'files:approve-batch
        {--from= : Kleinste Datei-ID}
        {--to= : Größte Datei-ID}
        {--user= : Benutzer-ID des Prüfers}
        {--limit=100 : Höchstens so viele in diesem Lauf}
        {--except=* : Diese Datei-IDs auslassen}
        {--dry-run : Nur zählen, nichts freigeben}';

    protected $description = 'Wartende Dateien eines ID-Bereichs still freigeben (eine Telegram-Zusammenfassung)';

    public function handle(TelegramNotificationService $telegram): int
    {
        [$from, $to, $user] = array_map('intval', [$this->option('from'), $this->option('to'), $this->option('user')]);
        if ($from < 1 || $to < $from) {
            $this->error('--from und --to sind Pflicht.');

            return self::FAILURE;
        }
        if (! DB::table('users')->where('id', $user)->exists()) {
            $this->error('--user=<ID> fehlt oder unbekannt.');

            return self::FAILURE;
        }

        $waiting = File::where('status', 'pending')->whereBetween('id', [$from, $to])
            ->whereNotIn('id', array_map('intval', $this->option('except')));
        $ready = (clone $waiting)->where('virus_scanned', true)->where('virus_clean', true);
        $notReady = (clone $waiting)->count() - (clone $ready)->count();
        $this->info('Wartend: '.(clone $waiting)->count().', davon noch nicht geprüft oder auffällig: '.$notReady);
        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        // Der TelegramObserver meldet sonst jede Freigabe einzeln.
        $enabled = config('services.telegram.enabled');
        config(['services.telegram.enabled' => false]);
        $done = $failed = 0;
        try {
            foreach ((clone $ready)->orderBy('id')->limit(max(1, (int) $this->option('limit')))->pluck('id') as $id) {
                $file = File::with(['category', 'user'])->find($id);
                if (! $file || $file->status !== 'pending') {
                    continue;
                }
                try {
                    $file->update(['status' => 'approved', 'reviewed_by' => $user, 'reviewed_at' => now(), 'published_at' => now()]);
                    $file->category?->increment('files_count');
                    $done++;
                } catch (Throwable $e) {
                    $failed++;
                    $this->warn("#{$id}: ".$e->getMessage());
                }
            }
        } finally {
            config(['services.telegram.enabled' => $enabled]);
        }

        $left = (clone $ready)->count();
        $this->info("Freigegeben: {$done}, Fehler: {$failed}, noch offen: {$left}");
        if ($done) {
            $telegram->send("✅ <b>Sammelfreigabe</b>: {$done} Dateien veröffentlicht, {$left} noch offen");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
