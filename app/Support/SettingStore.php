<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Alle Einstellungen auf einmal statt einer Abfrage je Setting::get (es waren 33 auf jeder Seite).
 * Je Anfrage einmal aus dem Cache. Jede Änderung über das Model leert ihn; direkte SQL-Änderungen wirken nach höchstens TTL Sekunden.
 */
class SettingStore
{
    public const CACHE_KEY = 'settings:all:v1';

    private const TTL = 60;

    /** Solange steht nach einer Änderung eine Marke im Cache, damit niemand eben noch gelesene alte Werte ablegt. */
    private const CHANGED_SECONDS = 5;

    /** Längere Werte (Merklisten der Hintergrundläufe) kommen nicht in den Cache, sonst lädt sie jede Seite mit. */
    private const MAX_LENGTH = 8000;

    /** Warteschlangen und lange Befehle sollen Änderungen anderer Prozesse bald sehen. */
    private const KEEP_SECONDS = 2;

    /** @var array<string, array{0: string, 1: mixed}|null>|null */
    private ?array $rows = null;

    private float $loadedAt = 0;

    /** @return array{0: string, 1: mixed}|null [type, value] */
    public function find(string $key): ?array
    {
        if ($this->rows === null || microtime(true) - $this->loadedAt > self::KEEP_SECONDS) {
            $this->rows = $this->load();
            $this->loadedAt = microtime(true);
        }
        if (! array_key_exists($key, $this->rows)) {
            return null;
        }
        if ($this->rows[$key] !== null) {
            return $this->rows[$key];
        }
        $row = DB::table('settings')->where('key', $key)->first(['type', 'value']);

        return $row ? [$row->type, $row->value] : null;
    }

    public function flush(): void
    {
        $this->rows = null;
        $this->markChanged();
        if (DB::transactionLevel() > 0) {
            // Erst nach dem Commit sehen andere den neuen Wert, bis dahin könnten sie den alten wieder ablegen
            DB::afterCommit(fn () => $this->markChanged());
        }
    }

    private function load(): array
    {
        if (DB::transactionLevel() > 0) {
            return $this->read(); // noch nicht bestätigte Werte gehören nicht in den gemeinsamen Cache
        }
        try {
            $rows = Cache::get(self::CACHE_KEY);
        } catch (\Throwable) {
            return $this->read(); // Redis weg: wie früher aus der Datenbank
        }
        if (is_array($rows)) {
            return $rows;
        }
        $rows = $this->read();
        rescue(fn () => Cache::add(self::CACHE_KEY, $rows, self::TTL), report: false); // überschreibt die Marke nicht

        return $rows;
    }

    private function read(): array
    {
        return Setting::query()->toBase()->get(['key', 'type', 'value'])
            ->mapWithKeys(fn ($r) => [$r->key => strlen((string) $r->value) > self::MAX_LENGTH ? null : [$r->type, $r->value]])
            ->all();
    }

    private function markChanged(): void
    {
        rescue(fn () => Cache::put(self::CACHE_KEY, 'changed', self::CHANGED_SECONDS), report: false);
    }
}
