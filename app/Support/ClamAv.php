<?php

namespace App\Support;

use App\Models\File;

/**
 * ClamAV mit eigener, aktueller Signatur-Datenbank in storage/app/clamav-db.
 * Der System-Dienst freshclam läuft auf dem Server nicht (braucht Root) – darum
 * aktualisiert `clamav:update` die Signaturen als App-Benutzer.
 */
class ClamAv
{
    /** Steht im Ergebnis, bis `wolffiles:virus-scan --new` (jede Minute) die Datei geprüft hat. */
    public const WAITING = 'Waiting for the scan';

    /**
     * Datei zur Prüfung anmelden. Geprüft wird nicht in der Warteschlange: Die Arbeitsprozesse dürfen
     * nur 512 MB Speicher nutzen, clamscan braucht für die Signaturen etwa 1 GB und wurde dort beendet.
     */
    public static function request(File $file): void
    {
        $file->update([
            'virus_scanned' => false,
            'virus_clean' => null,
            'virus_scan_result' => config('services.clamav.enabled') ? self::WAITING : null,
        ]);
    }
    /** So beginnt die Meldung „zu viel Inhalt, nicht alles geprüft“ (zum Beispiel über 10.000 Dateien in einem Archiv). */
    public const INCOMPLETE = 'Heuristics.Limits.Exceeded';

    public static function dbDir(): string
    {
        return storage_path('app/clamav-db');
    }

    /** "--database=…" für clamscan, falls die eigene Datenbank existiert. */
    public static function dbArg(): string
    {
        $d = self::dbDir();
        foreach (['main.cvd', 'main.cld'] as $f) {
            if (is_file($d . '/' . $f)) {
                return ' --database=' . escapeshellarg($d);
            }
        }

        return '';
    }

    public static function configFile(): string
    {
        $d = self::dbDir();
        if (! is_dir($d)) {
            mkdir($d, 0755, true);
        }
        $conf = $d . '/freshclam.conf';
        $want = "DatabaseDirectory {$d}\nDatabaseMirror database.clamav.net\nUpdateLogFile " . storage_path('logs/freshclam.log') . "\nForeground yes\n";
        if (! is_file($conf) || file_get_contents($conf) !== $want) {
            file_put_contents($conf, $want);
        }

        return $conf;
    }

    /**
     * Alle Dateien eines Ordners mit einem einzigen Start prüfen (das Laden der Signaturen dauert am längsten).
     *
     * @param  ?int  $seconds  Danach wird clamscan beendet (Code 124, also ein Fehler); null = ohne Grenze
     * @param  bool  $limits  Auch melden, wenn clamscan etwas ausgelassen hat (self::INCOMPLETE). Ohne das heißt es dann nur „OK“.
     * @return array{code:int, threats:array<int|string,string>, output:string} code: 0 sauber, 1 Fund, sonst Fehler
     */
    public static function scanDir(string $dir, ?int $seconds = null, bool $limits = false): array
    {
        exec(($seconds ? "timeout -k 10 {$seconds} " : '') . 'nice -n 15 clamscan' . self::dbArg() . ' --no-summary --infected --max-filesize=600M --max-scansize=2000M --max-scantime=600000' . ($limits ? ' --alert-exceeds-max=yes' : '') . ' -r '
            . escapeshellarg($dir) . ' 2>&1', $out, $code);

        return ['code' => $code, 'threats' => self::threats($out), 'output' => implode("\n", array_slice($out, -5))];
    }

    /** Grund eines Fehlers; ohne Ausgabe wurde clamscan meist von außen beendet (Neustart, Speicher). */
    public static function error(array $scan): string
    {
        return trim($scan['output']) !== '' ? trim($scan['output']) : "clamscan stopped without a message (code {$scan['code']})";
    }

    /**
     * Zeilen wie "/tmp/x/123: Win.Trojan.Agent-1 FOUND" => ['123' => 'Win.Trojan.Agent-1']
     *
     * @param  list<string>  $lines
     * @return array<int|string,string>
     */
    public static function threats(array $lines): array
    {
        $found = [];
        foreach ($lines as $line) {
            if (preg_match('#^(.+): (\S.*) FOUND$#', $line, $m)) {
                $found[basename($m[1])] = $m[2];
            }
        }

        return $found;
    }
}
