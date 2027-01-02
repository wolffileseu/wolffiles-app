<?php

namespace App\Console\Commands;

use Exception;
use Log;
use App\Models\File;
use App\Support\ClamAv;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class VirusScanFiles extends Command
{
    protected $signature = 'wolffiles:virus-scan
        {--dry-run : Show what would be scanned without scanning}
        {--force : Re-scan files that were already scanned}
        {--limit=0 : Limit number of files (0 = all)}
        {--new : Only new uploads that are waiting for their first scan}
        {--file-id= : Scan a specific file ID}
        {--budget=0 : Stop after this many minutes (0 = no limit)}
        {--part= : Share the work between several runs, e.g. 1/3, 2/3 and 3/3}';

    protected $description = 'Scan uploaded files with ClamAV and log results (never deletes files)';

    private string $clamPath;
    private int $scanned = 0;
    private int $clean = 0;
    private int $infected = 0;
    private int $errors = 0;
    private array $infectedFiles = [];

    public function handle(): int
    {
        // Läuft jede Minute: ohne neue Datei sofort fertig
        if ($this->option('new') && ! File::where('virus_scan_result', ClamAv::WAITING)->exists()) {
            return 0;
        }

        $this->info('🛡️  Wolffiles Virus Scanner');
        $this->info('==========================');
        $this->warn('Mode: SCAN ONLY — no files will be deleted.');
        $this->newLine();

        $version = trim((string) shell_exec('clamscan' . ClamAv::dbArg() . ' --version 2>/dev/null'));
        if ($version === '') {
            $this->error('ClamAV not found! Install with: sudo dnf install clamav');
            return 1;
        }
        $this->clamPath = $version;
        $this->info("Version: {$version}");
        $this->newLine();

        // Der stündliche Lauf hält sich zurück, solange von Hand gestartete Teile (--part) arbeiten
        $part = (string) $this->option('part');
        if ($part === '' && Cache::has('virus-scan:parts')) {
            $this->info('Parts are running, nothing to do.');
            return 0;
        }

        // Build query
        $query = File::query();

        if ($fileId = $this->option('file-id')) {
            $query->where('id', $fileId);
        } elseif ($this->option('new')) {
            $query->where('virus_scan_result', ClamAv::WAITING);
        } elseif (!$this->option('force')) {
            $query->where(function ($q) {
                $q->where('virus_scanned', false)
                  ->orWhereNull('virus_scanned');
            });
        }

        if (preg_match('#^([1-9]\d*)/([1-9]\d*)$#', $part, $m)) {
            $query->whereRaw('id % ? = ?', [(int) $m[2], (int) $m[1] % (int) $m[2]]);
        }

        if ($limit = (int) $this->option('limit')) {
            $query->limit($limit);
        }

        // Programme und Archive zuerst, reine Maps (pk3) danach
        $files = $query->orderByRaw("file_name LIKE '%.pk3'")->orderBy('id')->get(['id', 'title', 'file_name', 'file_path', 'file_size']);

        if ($files->isEmpty()) {
            $this->info('No files to scan. Use --force to re-scan all files.');
            return 0;
        }

        $this->info("Found {$files->count()} file(s) to scan.");
        if ($this->option('dry-run')) {
            return 0;
        }

        $until = (int) $this->option('budget') ? time() + 60 * (int) $this->option('budget') : PHP_INT_MAX;
        $batch = [];
        $bytes = 0;
        foreach ($files as $i => $file) {
            $batch[] = $file;
            $bytes += (int) $file->file_size;
            if (count($batch) >= 150 || $bytes >= 300 * 1024 ** 2 || $i === $files->count() - 1) {
                $part !== '' && Cache::put('virus-scan:parts', 1, now()->addMinutes(40));
                $this->scanBatch($batch);
                $this->line(now()->format('H:i:s') . ' ' . ($i + 1) . '/' . $files->count() . " clean {$this->clean}, infected {$this->infected}, errors {$this->errors}");
                [$batch, $bytes] = [[], 0];
                if (time() > $until) {
                    $this->info('Time is up, the rest follows in the next run.');
                    break;
                }
            }
        }
        $this->newLine();

        // Summary
        $this->info('╔══════════════════════════════╗');
        $this->info('║       SCAN RESULTS           ║');
        $this->info('╠══════════════════════════════╣');
        $this->info("║  Scanned:  {$this->scanned}");
        $this->info("║  Clean:    {$this->clean}");
        if ($this->infected > 0) {
            $this->error("║  INFECTED: {$this->infected}");
        } else {
            $this->info("║  Infected: {$this->infected}");
        }
        $this->info("║  Errors:   {$this->errors}");
        $this->info('╚══════════════════════════════╝');

        // List infected files
        if (!empty($this->infectedFiles)) {
            $this->newLine();
            $this->error('⚠️  INFECTED FILES:');
            $this->table(
                ['ID', 'Title', 'File', 'Threat'],
                $this->infectedFiles
            );
        }

        // Write log file
        $this->writeLog();

        return $this->infected > 0 ? 2 : 0;
    }

    /** @param list<File> $files */
    private function scanBatch(array $files): void
    {
        $dir = storage_path('app/temp/scan-' . getmypid());
        @mkdir($dir, 0700, true);
        $here = [];

        try {
            foreach ($files as $file) {
                try {
                    $stream = $file->file_path ? Storage::disk('s3')->readStream($file->file_path) : null;
                } catch (Exception) {
                    $stream = null;
                }
                // Der Name ist nur die Nummer: Dateinamen von Nutzern kommen nie in den Pfad
                if (!$stream || !file_put_contents("{$dir}/{$file->id}", $stream)) {
                    $this->errors++;
                    $this->updateFile($file, ! $this->option('new'), null, 'Scan error: file not readable on S3');
                    continue;
                }
                $here[] = $file;
            }
            if (!$here) {
                return;
            }

            $scan = ClamAv::scanDir($dir);
            if ($scan['code'] > 1 && count($here) > 1) {
                // Ein Fehler darf nicht für die anderen gelten: einzeln wiederholen
                $this->cleanUp($dir);
                foreach ($here as $file) {
                    $this->scanBatch([$file]);
                }
                return;
            }

            foreach ($here as $file) {
                $threat = $scan['threats'][(string) $file->id] ?? null;
                $this->scanned++;
                if ($threat !== null) {
                    $this->infected++;
                    $this->infectedFiles[] = [$file->id, Str::limit($file->title, 30), $file->file_name, $threat];
                    $this->updateFile($file, true, false, "INFECTED: {$threat}");
                    Log::warning("VirusScan: INFECTED [{$file->id}] {$file->title}: {$threat}");
                } elseif ($scan['code'] > 1) {
                    $this->errors++;
                    // Neue Datei: nicht als geprüft merken, der stündliche Lauf versucht es noch einmal
                    $this->updateFile($file, ! $this->option('new'), null, 'Scan error: ' . mb_substr(ClamAv::error($scan), 0, 200));
                    Log::error("VirusScan: Error [{$file->id}]: {$scan['output']}");
                } else {
                    $this->clean++;
                    $this->updateFile($file, true, true, 'Clean');
                }
            }
        } finally {
            $this->cleanUp($dir);
        }
    }

    private function cleanUp(string $dir): void
    {
        array_map('unlink', glob($dir . '/*') ?: []);
        @rmdir($dir);
    }

    private function updateFile(File $file, bool $scanned, ?bool $clean, string $result): void
    {
        // Inzwischen ersetzt: Das Ergebnis gehört zur alten Datei, die neue ist selbst angemeldet
        $now = File::find($file->id);
        if (! $now || $now->file_path !== $file->file_path) {
            return;
        }

        // Neue Datei mit Fund: ablehnen (mit Events, darüber geht auch die Nachricht ans Team)
        if ($clean === false && ($now->status === 'pending' || $now->virus_scan_result === ClamAv::WAITING)) {
            $now->update([
                'virus_scanned' => true,
                'virus_clean' => false,
                'virus_scan_result' => $result,
                'status' => 'rejected',
                'rejection_reason' => 'Virus detected: ' . Str::after($result, 'INFECTED: '),
            ]);

            return;
        }

        $known = $clean === false && in_array(DB::table('files')->where('id', $file->id)->value('virus_clean'), [0, '0', false], true);

        // Ohne Events und ohne updated_at: Die Prüfung ist keine Änderung an der Datei
        DB::table('files')->where('id', $file->id)->update([
            'virus_scanned' => $scanned,
            'virus_clean' => $clean,
            'virus_scan_result' => $result,
        ]);

        // Darum hier von Hand: neuer Fund ans Team
        if ($clean === false && ! $known) {
            app(\App\Services\StaffDm::class)->virus($file);
        }
    }

    private function writeLog(): void
    {
        $logDir = storage_path('logs');
        $logFile = $logDir . '/virus-scan-' . now()->format('Y-m-d_H-i-s') . '.log';

        $log = "Wolffiles Virus Scan Report\n";
        $log .= "Date: " . now()->format('Y-m-d H:i:s') . "\n";
        $log .= "Scanner: {$this->clamPath}\n";
        $log .= str_repeat('=', 50) . "\n\n";
        $log .= "Total Scanned: {$this->scanned}\n";
        $log .= "Clean: {$this->clean}\n";
        $log .= "Infected: {$this->infected}\n";
        $log .= "Errors: {$this->errors}\n\n";

        if (!empty($this->infectedFiles)) {
            $log .= "INFECTED FILES:\n";
            $log .= str_repeat('-', 50) . "\n";
            foreach ($this->infectedFiles as $inf) {
                $log .= "  ID: {$inf[0]} | {$inf[1]} | {$inf[2]} | {$inf[3]}\n";
            }
        } else {
            $log .= "No infected files found.\n";
        }

        file_put_contents($logFile, $log);

        $this->info("Log saved: {$logFile}");
    }
}