<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Größe von Datenbank und Dateispeicher. Gezählt wird nachts (stats:storage), die Seite liest nur das Ergebnis. */
class StorageStats
{
    public const KEY = 'storage_stats';

    /** @return array{database: int, files: int, archive: int, other: int, total: int, objects: int, measured_at: string} */
    public function measure(): array
    {
        $sum = ['files' => 0, 'archive' => 0, 'other' => 0];
        $objects = 0;
        foreach ($this->objects() as $key => $size) {
            $top = explode('/', (string) $key, 2)[0];
            $sum[in_array($top, ['files', 'archive'], true) ? $top : 'other'] += $size;
            $objects++;
        }
        // Ein leerer Speicher ist ein Fehler, kein Messwert: den alten Stand nicht überschreiben
        if ($objects === 0) {
            throw new \RuntimeException('Dateispeicher lieferte keine Dateien.');
        }

        $stats = ['database' => $this->databaseBytes(), ...$sum, 'total' => array_sum($sum), 'objects' => $objects, 'measured_at' => now()->toIso8601String()];
        Setting::set(self::KEY, $stats, 'json', 'system');

        return $stats;
    }

    /** Letzter Stand oder null, solange noch nie gezählt wurde. */
    public static function latest(): ?array
    {
        $stats = Setting::get(self::KEY);

        return is_array($stats) && isset($stats['total'], $stats['database'], $stats['files'], $stats['archive'], $stats['other'], $stats['measured_at']) ? $stats : null;
    }

    /** Bytes als „755,2 GB“ oder „1,24 TB“ (1 GB = 1.000.000.000 Bytes), Zahl in der Schreibweise der Sprache. */
    public static function format(int $bytes): string
    {
        [$value, $unit, $digits] = $bytes >= 1e12 ? [$bytes / 1e12, 'TB', 2] : ($bytes >= 1e9 ? [$bytes / 1e9, 'GB', 1] : [$bytes / 1e6, 'MB', 1]);

        return number_format($value, $digits, app()->getLocale() === 'en' ? '.' : ',', '')."\u{00A0}".$unit;
    }

    /** @return iterable<string, int> Pfad => Größe */
    protected function objects(): iterable
    {
        $pages = Storage::disk('s3')->getClient()->getPaginator('ListObjectsV2', ['Bucket' => config('filesystems.disks.s3.bucket')]);
        foreach ($pages as $page) {
            foreach ($page['Contents'] ?? [] as $object) {
                yield $object['Key'] => (int) $object['Size'];
            }
        }
    }

    protected function databaseBytes(): int
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return 0;
        }

        return (int) DB::scalar('SELECT SUM(data_length + index_length) FROM information_schema.tables WHERE table_schema = DATABASE()');
    }
}
