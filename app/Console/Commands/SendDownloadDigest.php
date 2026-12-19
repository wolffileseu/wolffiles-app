<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\DownloadDigest;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Schickt Usern mit downloads = 'daily' eine Mail mit den Downloads ihrer Dateien vom Vortag.
 * Eigene Downloads des Uploaders werden nicht mitgezählt.
 */
class SendDownloadDigest extends Command
{
    protected $signature = 'notifications:download-digest {--date= : Tag (Y-m-d), Standard: gestern} {--dry-run}';

    protected $description = 'Tägliche Download-Zusammenfassung per E-Mail an Uploader senden';

    public function handle(): int
    {
        $day   = $this->option('date') ? Carbon::parse($this->option('date')) : now()->subDay();
        $from  = $day->copy()->startOfDay();
        $until = $day->copy()->endOfDay();

        // Nur User mit Modus 'daily' (JSON-Spalte, daher in PHP filtern – wenige Datensätze)
        $users = User::query()
            ->whereNotNull('notification_preferences')
            ->where('notification_preferences', 'like', '%daily%')
            ->get()
            ->filter(fn (User $u) => $u->downloadNotificationMode() === 'daily');

        $sent = 0;

        foreach ($users as $user) {
            $rows = DB::table('downloads')
                ->join('files', 'files.id', '=', 'downloads.file_id')
                ->where('files.user_id', $user->id)
                ->whereBetween('downloads.created_at', [$from, $until])
                ->where(fn ($q) => $q->whereNull('downloads.user_id')->orWhere('downloads.user_id', '!=', $user->id))
                ->groupBy('files.id', 'files.title', 'files.slug')
                ->orderByDesc(DB::raw('COUNT(*)'))
                ->get(['files.id', 'files.title', 'files.slug', DB::raw('COUNT(*) as downloads')]);

            if ($rows->isEmpty()) {
                continue;
            }

            $this->line("{$user->name}: {$rows->sum('downloads')} Downloads in {$rows->count()} Dateien");

            if (! $this->option('dry-run')) {
                $user->notify(new DownloadDigest($rows->all(), $from->toDateString()));
            }
            $sent++;
        }

        $this->info("Zusammenfassungen: {$sent}");

        return self::SUCCESS;
    }
}
