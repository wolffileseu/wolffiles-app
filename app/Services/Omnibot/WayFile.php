<?php

namespace App\Services\Omnibot;

use RuntimeException;

/**
 * Liest Wegpunkt-Dateien (.way) von Omni-Bot, Fassung 7 bis 9 (andere gibt es in der Sammlung nicht).
 * Aufbau nach Omni-Bot 0.93: PathPlannerWaypoint.h, WaypointSerializer_V7.cpp und _V9.cpp.
 * Der Inhalt ist fremd: jede Länge wird gegen den Rest der Datei geprüft, ausgeführt wird nichts.
 */
class WayFile
{
    /** Die größte echte Datei hat 216 KB. */
    public const MAX_BYTES = 2 * 1024 * 1024;

    private const HEADER = 293; // Fassung, Anzahl, 32 Zeichen Datum, 232 Zeichen Bemerkung, 6 Kommazahlen

    private int $at = self::HEADER;

    private function __construct(private readonly string $data) {}

    /** @return array{ok: bool, error: ?string, version: ?int, nodes: int, links: int, saved: ?string} */
    public static function inspect(string $data): array
    {
        $out = ['ok' => false, 'error' => null, 'version' => null, 'nodes' => 0, 'links' => 0, 'saved' => null];
        if ($data === '') {
            return ['error' => 'empty'] + $out;
        }
        if (strlen($data) > self::MAX_BYTES) {
            return ['error' => 'too_large'] + $out;
        }
        $version = ord($data[0]);
        if ($version < 7 || $version > 9 || strlen($data) < self::HEADER) {
            return ['error' => ScriptFile::junk($data) ?? 'not_way'] + $out;
        }
        $count = unpack('V', $data, 1)[1];
        $out = ['version' => $version, 'saved' => self::date(substr($data, 5, 32))] + $out;
        if ($count === 0) {
            return ['error' => 'no_nodes'] + $out;
        }
        if ($count * ($version === 9 ? 14 : 41) > strlen($data)) {
            return ['error' => 'damaged'] + $out;
        }
        try {
            $file = new self($data);
            $links = $file->{$version === 9 ? 'walk9' : 'walk7'}($count);
        } catch (RuntimeException) {
            return ['error' => 'damaged'] + $out;
        }
        if ($file->at !== strlen($data)) { // hinter dem letzten Punkt hängt etwas Fremdes
            return ['error' => 'damaged'] + $out;
        }
        if ($links === 0 && $count > 1) {
            return ['error' => 'no_links', 'nodes' => $count] + $out;
        }

        return ['ok' => true, 'nodes' => $count, 'links' => $links] + $out;
    }

    /** Datum wie von asctime(), z. B. „Sun May 31 01:42:41 2015“; ohne Zeitzone, darum nur der Tag. */
    private static function date(string $stamp): ?string
    {
        if (! preg_match('/^\w{3} (\w{3}) +(\d{1,2}) [\d:]{8} (\d{4})/', $stamp, $m)) {
            return null;
        }
        $month = array_search($m[1], ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'], true);

        return $month !== false && checkdate($month + 1, (int) $m[2], (int) $m[3]) && (int) $m[3] >= 2003
            ? sprintf('%04d-%02d-%02d', $m[3], $month + 1, $m[2]) : null;
    }

    private function walk9(int $count): int
    {
        $links = 0;
        for ($i = 0; $i < $count; $i++) {
            $mask = $this->byte();
            if ($mask & 32) {
                $this->packed();            // Nummer
            }
            $this->skip($mask & 64 ? 24 : 12); // Ort, Blickrichtung
            if ($mask & 1) {
                $this->packed();            // Merkmale
            }
            if ($mask & 8) {
                $this->skip(1);             // Radius
            } elseif ($mask & 16) {
                $this->skip(4);
            }
            if ($mask & 2) {
                $this->skip($this->packed()); // Name
            }
            if ($mask & 4) {
                for ($n = $this->packed(); $n > 0; $n--) {
                    $this->skip($this->packed());
                    $this->skip($this->packed());
                }
            }
            for ($n = $this->packed(); $n > 0; $n--) {
                $to = $this->packed();
                $this->target($i + ($to & 1 ? ~($to >> 1) : $to >> 1), $count);
                $links++;
            }
        }

        return $links;
    }

    private function walk7(int $count): int
    {
        $this->skip(4); // nächste freie Nummer
        $links = 0;
        for ($i = 0; $i < $count; $i++) {
            $this->skip(20); // Ort, Merkmale
            $this->skip($this->long());
            for ($n = $this->byte(); $n > 0; $n--) {
                $this->skip($this->byte());
                $this->skip($this->byte());
            }
            for ($n = $this->byte(); $n > 0; $n--) {
                $this->target($this->long(), $count);
                $this->skip(4);
                $links++;
            }
            $this->skip(24); // Radius, Blickrichtung, Nummer, ungenutzt
        }

        return $links;
    }

    private function skip(int $bytes): void
    {
        if ($bytes < 0 || $this->at + $bytes > strlen($this->data)) {
            throw new RuntimeException('Datei endet mitten in einem Punkt');
        }
        $this->at += $bytes;
    }

    private function byte(): int
    {
        $this->skip(1);

        return ord($this->data[$this->at - 1]);
    }

    private function long(): int
    {
        $this->skip(4);

        return unpack('V', $this->data, $this->at - 4)[1];
    }

    /** Zahl in Stücken zu 7 Bit; das letzte Stück trägt das oberste Bit. */
    private function packed(): int
    {
        for ($value = $shift = 0; $shift <= 63; $shift += 7) {
            $byte = $this->byte();
            $value |= ($byte & 127) << $shift;
            if ($byte & 128) {
                return $value;
            }
        }
        throw new RuntimeException('Zahl zu lang');
    }

    private function target(int $to, int $count): void
    {
        if ($to < 0 || $to >= $count) {
            throw new RuntimeException('Verbindung ins Leere');
        }
    }
}
