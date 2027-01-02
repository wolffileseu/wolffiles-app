<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Fasst fast gleiche Bilder des Symbol-Scans zusammen: gleiche Textur, nur anders gespeichert, heller oder dunkler.
 * Entscheidet nichts. Im Zweifel bleiben Bilder getrennt, denn ein Stapel wird mit einem Klick geprüft.
 *
 * Gemessen an den 4344 Bildern der ersten Prüfung: Der Abdruck allein reicht nicht. Schon ab Abstand 4 lagen
 * Scheiben mit verschiedenen Zahlen zusammen, ab 5 Fahrzeuge mit und ohne Reichsadler, denn das Zeichen ist klein.
 * Deshalb muss zusätzlich jede Stelle des Bildes passen (sameDetails).
 */
class SymbolGroups
{
    /** So viele der 256 Bits dürfen höchstens abweichen. */
    public const MAX_DISTANCE = 12;

    /** So ähnlich (höchstens 1) muss sich auch die unähnlichste Stelle sein. */
    public const MIN_DETAIL = 0.9;

    private const SIZE = 96;

    private const BLOCK = 8;

    /** dHash des Vorschaubilds: je Bit, ob es nach rechts heller wird (64 Hex-Zeichen). Null, wenn es kein Bild ist. */
    public static function fingerprint(?string $thumb): ?string
    {
        $gray = self::gray($thumb, 17, 16);
        if (! $gray) {
            return null;
        }
        $hex = '';
        for ($i = 0; $i < 272; $i += 17) {
            $bits = 0;
            for ($x = 0; $x < 16; $x++) {
                $bits = $bits << 1 | ($gray[$i + $x + 1] > $gray[$i + $x] ? 1 : 0);
            }
            $hex .= sprintf('%04x', $bits);
        }

        return $hex;
    }

    /** Anzahl der Bits, in denen sich zwei Abdrücke unterscheiden. */
    public static function distance(string $a, string $b): int
    {
        $sum = 0;
        foreach (count_chars(hex2bin($a) ^ hex2bin($b), 1) as $byte => $times) {
            $sum += substr_count(decbin($byte), '1') * $times;
        }

        return $sum;
    }

    /** Stimmt das Bild an jeder Stelle überein? Helligkeit und Kontrast zählen nicht, ein anderes Zeichen schon. */
    public static function sameDetails(?string $thumbA, ?string $thumbB): bool
    {
        $a = self::gray($thumbA, self::SIZE, self::SIZE);
        $b = self::gray($thumbB, self::SIZE, self::SIZE);
        if (! $a || ! $b) {
            return false;
        }
        $n = self::BLOCK ** 2;
        for ($top = 0; $top <= self::SIZE - self::BLOCK; $top += self::BLOCK / 2) {
            for ($left = 0; $left <= self::SIZE - self::BLOCK; $left += self::BLOCK / 2) {
                $sa = $sb = $aa = $bb = $ab = 0;
                for ($y = $top; $y < $top + self::BLOCK; $y++) {
                    for ($i = $y * self::SIZE + $left, $end = $i + self::BLOCK; $i < $end; $i++) {
                        $p = $a[$i];
                        $q = $b[$i];
                        $sa += $p;
                        $sb += $q;
                        $aa += $p * $p;
                        $bb += $q * $q;
                        $ab += $p * $q;
                    }
                }
                // Korrelation; die 64 (8 Helligkeitsstufen) lässt das Rauschen leerer Flächen nicht zählen
                $both = $ab / $n - $sa * $sb / $n ** 2 + 64;
                if ($both / sqrt(($aa / $n - ($sa / $n) ** 2 + 64) * ($bb / $n - ($sb / $n) ** 2 + 64)) < self::MIN_DETAIL) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Bilder ohne Gruppe einordnen. Verglichen wird nur mit dem ersten Bild jeder Gruppe (group_id = eigene Nummer),
     * damit sich keine Kette vom einen zum ganz anderen Bild bildet.
     *
     * @return array{images: int, joined: int}
     */
    public static function assign(): array
    {
        $images = $joined = 0;
        $index = $prints = [];
        foreach (DB::table('symbol_scan_images')->whereColumn('group_id', 'id')->whereNotNull('fingerprint')->pluck('fingerprint', 'id') as $id => $print) {
            self::remember($index, $prints, $id, $print);
        }
        $thumb = fn (int $id) => DB::table('symbol_scan_images')->where('id', $id)->value('thumb');

        DB::table('symbol_scan_images')->whereNull('group_id')->select('id', 'fingerprint', 'thumb')->chunkById(200, function ($rows) use (&$images, &$joined, &$index, &$prints, $thumb) {
            $found = [];
            foreach ($rows as $row) {
                $print = $row->fingerprint ?? self::fingerprint($row->thumb);
                $group = $row->id;
                foreach ($print ? self::near($index, $prints, $print) : [] as $id) {
                    if (self::sameDetails($row->thumb, $thumb($id))) {
                        $group = $id;
                        break;
                    }
                }
                if ($print && $group === $row->id) {
                    self::remember($index, $prints, $row->id, $print);
                }
                $images++;
                $joined += $group === $row->id ? 0 : 1;
                $found[$row->id] = ['fingerprint' => $print, 'group_id' => $group];
            }
            // Gesammelt schreiben: einzeln wartet jede Zeile auf die Platte
            DB::transaction(function () use ($found) {
                foreach ($found as $id => $values) {
                    DB::table('symbol_scan_images')->where('id', $id)->update($values);
                }
            });
        });

        return compact('images', 'joined');
    }

    /** Bei höchstens 12 falschen Bits sind von 16 Abschnitten mindestens 4 ganz gleich: erspart den Vergleich mit allen. */
    private static function near(array $index, array $prints, string $print): array
    {
        $hits = [];
        foreach (str_split($print, 4) as $i => $part) {
            foreach ($index["{$i}-{$part}"] ?? [] as $id) {
                $hits[$id] = ($hits[$id] ?? 0) + 1;
            }
        }
        $near = [];
        foreach ($hits as $id => $same) {
            if ($same >= 16 - self::MAX_DISTANCE && ($d = self::distance($print, $prints[$id])) <= self::MAX_DISTANCE) {
                $near[$id] = $d;
            }
        }
        asort($near);

        return array_keys($near);
    }

    private static function remember(array &$index, array &$prints, int $id, string $print): void
    {
        $prints[$id] = $print;
        foreach (str_split($print, 4) as $i => $part) {
            $index["{$i}-{$part}"][] = $id;
        }
    }

    /** @return list<float>|null Helligkeiten des verkleinerten Bilds */
    private static function gray(?string $data, int $width, int $height): ?array
    {
        $image = $data ? @imagecreatefromstring($data) : false;
        if (! $image) {
            return null;
        }
        $small = imagecreatetruecolor($width, $height);
        imagecopyresampled($small, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));
        $gray = [];
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $c = imagecolorat($small, $x, $y);
                $gray[] = 0.299 * ($c >> 16 & 255) + 0.587 * ($c >> 8 & 255) + 0.114 * ($c & 255);
            }
        }

        return $gray;
    }
}
