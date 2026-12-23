<?php

namespace App\Support;

/**
 * ClamAV mit eigener, aktueller Signatur-Datenbank in storage/app/clamav-db.
 * Der System-Dienst freshclam läuft auf dem Server nicht (braucht Root) – darum
 * aktualisiert `clamav:update` die Signaturen als App-Benutzer.
 */
class ClamAv
{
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
}
