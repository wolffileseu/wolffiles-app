<?php

namespace App\Services\Omnibot;

/**
 * Prüft Bot-Skripte (.gm, Sprache GameMonkey), ohne sie auszuführen: Text, Größe, Klammern, auffällige Befehle.
 * Die Dateien laufen später als Programm auf fremden Servern; was hier auffällt, muss ein Mensch ansehen.
 */
class ScriptFile
{
    /** Die größte echte Datei hat 198 KB. */
    public const MAX_BYTES = 512 * 1024;

    /** Befehle, die über die Bots hinaus auf Server oder Dateien wirken oder Code verstecken (Namen laut Omni-Bot 0.93). Auch ohne Klammer: f = ServerCommand; */
    private const SUSPICIOUS = 'ServerCommand|ServerScriptFunction|ExecCommandOnClient|RunScript|ExecScript|SetCvar|FileDelete|FileEnumerate|DumpConsoleToFile'
        .'|dumpGlobals|doString|globals|import|threadKillAll|typeRegister(?:Operator|Variable)';

    /** Harmlose Konsolenbefehle eines Bots; alles andere in ExecCommand fällt auf. */
    private const BOT_COMMANDS = '/^\s*(["\'`])\s*(kill|v?say(_team)?\b[\w ]*|vsay_(team|fireteam|buddy)\b[\w ]*|drawtriggers)\s*\1\s*\)/i';

    /** @return array{ok: bool, error: ?string, goals: int, warnings: list<string>} */
    public static function inspect(string $data, bool $goals = false): array
    {
        $out = ['ok' => false, 'error' => null, 'goals' => 0, 'warnings' => []];
        if (strlen($data) > self::MAX_BYTES) {
            return ['error' => 'too_large'] + $out;
        }
        if (trim($data) === '') {
            return ['error' => 'empty'] + $out;
        }
        if ($junk = self::junk($data)) {
            return ['error' => $junk] + $out;
        }
        if (preg_match('/[\x00-\x08\x0e-\x1f]/', $data)) {
            return ['error' => 'not_text'] + $out;
        }
        $code = self::code($data);
        if ($code === null || ! self::balanced($code)) {
            return ['error' => 'syntax'] + $out;
        }

        return ['ok' => true, 'goals' => $goals ? self::goals($code) : 0, 'warnings' => self::warnings($data, $code, $goals)] + $out;
    }

    /** Kein Inhalt, sondern die Meldung eines Programms oder einer Website (so gelangten früher kaputte Dateien in die Sammlung). */
    public static function junk(string $data): ?string
    {
        $start = ltrim(substr($data, 0, 200));

        return match (true) {
            str_starts_with($start, 'unrar-free') => 'unpack_log',
            (bool) preg_match('/^<(!doctype|html|h1|\?xml)/i', $start) => 'web_page',
            default => null,
        };
    }

    /** Gleicher Inhalt trotz anderer Zeilenenden. */
    public static function normalize(string $data): string
    {
        return rtrim(str_replace(["\r\n", "\r"], "\n", $data));
    }

    /** Der Text ohne Kommentare und mit gleich langen leeren Zeichenketten (Stellen bleiben gleich); null = etwas ist nicht geschlossen. */
    private static function code(string $data): ?string
    {
        $open = false;
        // Zeichenketten dürfen über Zeilen gehen. Possessiv und mit \z für Offenes: so wird jede Stelle nur einmal gelesen,
        // sonst rechnet eine Datei voller Anführungszeichen minutenlang
        $code = preg_replace_callback(
            '~//[^\n]*+|/\*(?:[^*]++|\*(?!/))*+(?:\*/|(\z))|"(?:[^"\\\\]++|\\\\.)*+(?:"|(\z)|\\\\)|`(?:[^`]++|``)*+(?:`|(\z))|\'(?:[^\'\\\\\n]|\\\\.){1,100}+\'~s',
            function ($m) use (&$open) {
                $open = $open || isset($m[1]) || isset($m[2]) || isset($m[3]) || ($m[0][0] === '"' && ! str_ends_with($m[0], '"'));

                return preg_replace('/[^\n]/', ' ', $m[0]);
            }, $data, flags: PREG_UNMATCHED_AS_NULL);

        return $code === null || $open ? null : $code;
    }

    /** Einträge der Tabelle _MG. GoalType zählt nicht: kurze Dateien (ab Omni-Bot 0.93) haben es nicht. */
    private static function goals(string $code): int
    {
        if (! preg_match('/\b_MG\s*=\s*\{/', $code, $m, PREG_OFFSET_CAPTURE)) {
            return 0;
        }
        preg_match_all('/\b[A-Za-z_]\w*\s*=\s*\{|[{}]/', $code, $tokens, 0, $m[0][1] + strlen($m[0][0]));
        $depth = $n = 0;
        foreach ($tokens[0] as $t) {
            if ($t === '}') {
                if (--$depth < 0) {
                    break;
                }
            } else {
                $n += $depth++ === 0 && $t !== '{' ? 1 : 0;
            }
        }

        return $n;
    }

    private static function balanced(string $code): bool
    {
        $open = [];
        preg_match_all('/[()\[\]{}]/', $code, $m);
        foreach ($m[0] as $c) {
            if (in_array($c, ['(', '[', '{'], true)) {
                $open[] = ['(' => ')', '[' => ']', '{' => '}'][$c];
            } elseif (array_pop($open) !== $c) {
                return false;
            }
        }

        return $open === [];
    }

    /** @return list<string> „Zeile 12: ServerCommand( … )“ */
    private static function warnings(string $data, string $code, bool $goals): array
    {
        $found = [];
        $note = function (int $at) use (&$found) {
            $found[$at] = true;
        };
        $show = function (int $at) use ($data) {
            $line = substr_count($data, "\n", 0, $at) + 1;
            $end = strpos($data, "\n", $at);

            return $line.': '.mb_scrub(mb_strimwidth(trim(mb_convert_encoding(substr($data, $at, ($end === false ? strlen($data) : $end) - $at), 'UTF-8', 'ISO-8859-1')), 0, 120, '…'), 'UTF-8');
        };
        preg_match_all('/(?<!\w)(?:'.self::SUSPICIOUS.')(?!\w)|(?<![\w.])File\s*\(/', $code, $m, PREG_OFFSET_CAPTURE);
        foreach ($m[0] as [, $at]) {
            $note($at);
        }
        preg_match_all('/(?<!\w)ExecCommand(?!\w)(?:\s*\()?/', $code, $m, PREG_OFFSET_CAPTURE);
        foreach ($m[0] as [$call, $at]) {
            if (! preg_match(self::BOT_COMMANDS, substr($data, $at + strlen($call), 200))) {
                $note($at);
            }
        }
        // Eine Ziel-Datei ist eine reine Tabelle
        if ($goals && preg_match('/\bfunction\s*\(/', $code, $m, PREG_OFFSET_CAPTURE)) {
            $note($m[0][1]);
        }
        ksort($found);

        // Wie viele fehlen, muss dastehen: sonst ließe sich das Schlimme hinter 30 Harmlosen verstecken
        return [...array_map($show, array_slice(array_keys($found), 0, 30)), ...(count($found) > 30 ? ['… + '.(count($found) - 30)] : [])];
    }
}
