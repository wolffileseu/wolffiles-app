<?php

namespace App\Support;

use App\Console\Commands\FilesApplyDetails;
use App\Models\File;
use App\Services\ReadmeCandidateService;
use DateTimeImmutable;
use ZipArchive;

/**
 * Liest aus den pk3 eines Uploads Spielart, Spielziele und ungefähres Erscheinungsdatum.
 * Im Zweifel bleibt eine Angabe leer: ein falscher Wert ist schlechter als keiner.
 *
 * Fakten je pk3: ['bsps' => [name => zeit], 'times' => [zeit, …], 'arenas' => [['map' => …, 'longname' => …, 'type' => …]], 'objdata' => [name => text], 'cut' => true, wenn nicht alles gelesen wurde]
 */
class MapFacts
{
    public const MAX_ENTRIES = 20000;

    public const MAX_TEXT_BYTES = 262144;

    /** Text je Upload, über alle pk3 darin: gepackt passt beliebig viel davon in eine kleine Datei. */
    public const MAX_TOTAL_BYTES = 4194304;

    private const MAX_GOALS = 16;

    /** Nur lesen, nichts entpacken; Archive kommen von Fremden. */
    public static function read(ZipArchive $zip, int &$budget = self::MAX_TOTAL_BYTES): array
    {
        $facts = ['bsps' => [], 'times' => [], 'arenas' => [], 'objdata' => [], 'cut' => $zip->numFiles > self::MAX_ENTRIES];
        for ($i = 0; $i < min($zip->numFiles, self::MAX_ENTRIES); $i++) {
            $stat = $zip->statIndex($i);
            if ($stat === false || str_ends_with($stat['name'], '/')) {
                continue;
            }
            $facts['times'][] = (int) $stat['mtime'];
            // Nur Dateien, die das Spiel selbst lädt: maps/<name>.bsp, maps/<name>.objdata, scripts/<name>.arena
            if (! preg_match('~^(?:maps/([^/\\\\]{1,64})\.(bsp|objdata)|scripts/([^/\\\\]{1,64})\.arena)$~iD', $stat['name'], $m)) {
                continue;
            }
            $name = strtolower(ReadmeCandidateService::clean($m[1]));
            if (strtolower($m[2]) === 'bsp') {
                $facts['bsps'][$name] = (int) $stat['mtime'];

                continue;
            }
            if ($stat['size'] > min($budget, self::MAX_TEXT_BYTES)) {
                $facts['cut'] = true;

                continue;
            }
            $budget -= $stat['size'];
            $text = ReadmeCandidateService::clean((string) $zip->getFromIndex($i, self::MAX_TEXT_BYTES));
            if (isset($m[3])) {
                array_push($facts['arenas'], ...self::arenas($text));
            } else {
                $facts['objdata'][$name] = $text;
            }
        }

        return $facts;
    }

    /** Was sich an der Datei ergänzen lässt, fertig für update(); gefüllte Felder bleiben. */
    public static function missing(File $file, array $facts, ?string $game = null): array
    {
        $names = [$file->title, pathinfo((string) $file->file_name, PATHINFO_FILENAME)];
        $item = self::derive($facts, $names, $file->game ?: $game ?: $file->testserverGame(), new DateTimeImmutable);
        $set = FilesApplyDetails::missing($file->getAttributes(), $item);
        if (isset($set['objectives'])) {
            $set['objectives'] = json_decode($set['objectives'], true); // das Model wandelt selbst um
        }

        return $set;
    }

    /** Angaben wie in der Liste von files:apply-details. */
    public static function derive(array $facts, array $names, ?string $game, DateTimeImmutable $now): array
    {
        $bsps = [];
        foreach ($facts as $pk3) {
            $bsps += $pk3['bsps'];
        }
        if (! $bsps || array_filter(array_column($facts, 'cut'))) {
            return [];
        }
        $arenas = array_values(array_filter(array_merge(...array_column($facts, 'arenas')), fn ($a) => isset($bsps[strtolower($a['map'] ?? '')])));

        $item = ['map_type' => self::mapType([...$names, ...array_map('strval', array_keys($bsps)), ...array_column($arenas, 'longname')], array_column($arenas, 'type'), count($bsps))];
        if ($released = self::released($facts, $game, $now)) {
            $item += ['released' => $released, 'released_approx' => true];
        }
        // Nur bei genau einer Map ist klar, zu wem die Ziele gehören
        if (count($bsps) === 1) {
            $name = array_key_first($bsps);
            $texts = array_values(array_unique(array_filter(array_map(fn ($pk3) => $pk3['objdata'][$name] ?? null, $facts))));
            if (count($texts) === 1 && $goals = self::objectives($texts[0])) {
                $item['objectives'] = ['en' => $goals];
            }
        }

        return array_filter($item, fn ($v) => $v !== null);
    }

    /** Nur eindeutige Fälle: ctf, Trickjump und Hide & Seek im Namen, oder die Map lässt allein Last Man Standing zu. */
    public static function mapType(array $names, array $arenaTypes, int $maps = 1): ?string
    {
        if ($maps !== 1) {
            return null;
        }
        $found = [];
        foreach ($names as $name) {
            // Farbcodes weg: "^2H&S" → "h&s"
            $name = strtolower((string) preg_replace('/\^[^\s^]/', '', (string) $name));
            if (preg_match('/(?<![a-z])ctf(?![a-z])/', $name)) {
                $found['ctf'] = true;
            }
            if (preg_match('/trick[\s_-]?jump|gamma[\s_-]?jump|(?<![a-z0-9])tj(?![a-z\'’])/u', $name)) {
                $found['trickjump'] = true;
            }
            // radarhns, adlernest_hns, "ET Beach H&S"; nicht "johns" oder "bahns"
            if (preg_match('/(?<![aeiou])hns(?![a-z])|hide\s*(?:and|n|\'n\'?|&)\s*seek|(?<![a-z0-9])h&s(?![a-z])/', $name)) {
                $found['hns'] = true;
            }
        }
        $types = preg_split('/[\s,;]+/', strtolower(implode(' ', $arenaTypes)), -1, PREG_SPLIT_NO_EMPTY);
        if ($types && array_unique($types) === ['wolflms']) {
            $found['lms'] = true;
        }

        return count($found) === 1 ? array_key_first($found) : null;
    }

    /** Monat der neuesten BSP; null, wenn die Zeitstempel nichts aussagen. */
    public static function released(array $facts, ?string $game, DateTimeImmutable $now): ?string
    {
        $newest = 0;
        foreach ($facts as $pk3) {
            if (! $pk3['bsps']) {
                continue;
            }
            // Alles in derselben Minute: neu gepackt, die echten Daten sind weg
            if (count($pk3['times']) > 1 && max($pk3['times']) - min($pk3['times']) <= 120) {
                return null;
            }
            $newest = max($newest, ...array_values($pk3['bsps']));
        }
        // RtCW erschien im November 2001, Enemy Territory im Mai 2003
        $first = strtotime(strtoupper((string) $game) === 'ET' ? '2003-05-01' : '2001-11-01');

        return $newest >= $first && $newest <= $now->getTimestamp() + 86400 ? date('Y-m', min($newest, $now->getTimestamp())) : null;
    }

    /** wm_objective_axis_desc 1 "Primary Objective:**Defend the tank" → ['axis' => ['Primary Objective: Defend the tank']] */
    public static function objectives(string $objdata): ?array
    {
        $goals = [];
        preg_match_all('/^[ \t]*(?:wm_objective_)?(axis|allied)_desc[ \t]+(?:(\d{1,2})[ \t]+)?"([^"\n]*)"/mi', $objdata, $found, PREG_SET_ORDER);
        foreach ($found as [, $side, $number, $text]) {
            $text = preg_replace(['/\^[^\s^]/', '/[*\s]+/u'], ['', ' '], str_replace('\n', ' ', $text));
            $text = trim((string) $text);
            if (mb_strlen($text) >= 8 && mb_strlen($text) <= 500) {
                $goals[strtolower($side) === 'axis' ? 'axis' : 'allies'][$number === '' ? 0 : (int) $number] = $text;
            }
        }
        foreach ($goals as &$list) {
            ksort($list);
            $list = array_slice(array_values(array_unique($list)), 0, self::MAX_GOALS);
        }
        unset($list);
        ksort($goals);

        return $goals && self::looksEnglish(implode(' ', array_merge(...array_values($goals)))) ? $goals : null;
    }

    /** Die Ziele werden als englischer Text gespeichert; anderes und Platzhalter bleiben weg. */
    private static function looksEnglish(string $text): bool
    {
        return preg_match('/\b(?:the|to|and|from|of)\b/i', $text)
            && ! preg_match('/\b(?:und|der|das|den|nicht|les|des|une|pour|het|een|los|las|lorem|blah|(?:axis|allied) objective \d+ description)\b/i', $text);
    }

    private static function arenas(string $text): array
    {
        preg_match_all('/\{([^{}]{1,4000})\}/', preg_replace('~//[^\n]*~', '', $text), $blocks);
        $arenas = [];
        foreach (array_slice($blocks[1], 0, 50) as $block) {
            preg_match_all('/^[ \t]*(map|longname|type)[ \t]+"([^"\n]*)"/mi', $block, $found, PREG_SET_ORDER);
            $arenas[] = array_column(array_map(fn ($f) => [strtolower($f[1]), trim($f[2])], $found), 1, 0);
        }

        return $arenas;
    }
}
