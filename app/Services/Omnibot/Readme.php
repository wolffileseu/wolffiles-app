<?php

namespace App\Services\Omnibot;

/** Beipackzettel der Downloads. Alle Angaben sind am Quelltext von Omni-Bot 0.93 und ET: Legacy geprüft. */
class Readme
{
    /** @param list<array> $maps Einträge des Verzeichnisses */
    public static function text(string $game, array $maps, array $missing = []): string
    {
        $et = $game === 'et';
        $notes = ['no_goals' => 'no goals: bots may wander or stand around', 'no_script' => 'no map script: goals have no order', 'incomplete' => 'unfinished waypoints'];
        $lines = [
            'Omni-Bot waypoints from https://wolffiles.eu/tools/omni-bot',
            '',
            'INSTALL',
            'Unpack this zip into your "omni-bot" folder. The files must end up in omni-bot/'.$game.'/nav.',
            ...($et ? [
                '  ET: Legacy       omni-bot is in the folder "legacy": legacy/omni-bot',
                '  other ET mods    the folder that omnibot_path points to',
                'Server config:  set omnibot_enable "1"',
                'Then load the map and type in the server console:  bot maxbots 10',
            ] : [
                'Omni-Bot for RtCW is its own mod: start the server with',
                '  +set fs_game omnibot +set omnibot_path "/path/to/omni-bot"   (before +map)',
                'Then type in the server console:  bot maxbots 6',
            ]),
            '',
            'BOTS DO NOT JOIN OR STAND STILL?',
            '  bot version          no answer: Omni-Bot is not loaded',
            '  bot waypoint_stats   0 waypoints: the .way file is missing or has another name than the map',
            '  bot show_goals       lists the goals of the map',
            'File names must match the .bsp exactly, on Linux also in upper and lower case.',
            'Files marked "0.9" need Omni-Bot 0.9 or newer.',
            '',
            'MAPS',
        ];
        foreach ($maps as $m) {
            if ($m['state'] !== 'broken') {
                $note = array_filter([($m['version'] ?? 0) >= 9 ? '0.9' : null, $notes[$m['state']] ?? null]);
                $lines[] = '  '.str_pad($m['label'], 32).' '.($m['nodes'] ?? 0).' waypoints, '.($m['goals'] ?? 0).' goals'.($note ? ' ('.implode('; ', $note).')' : '');
            }
        }
        if ($missing) {
            array_push($lines, '', 'NO WAYPOINTS KNOWN FOR', ...array_map(fn ($m) => '  '.$m, $missing));
        }

        return implode("\r\n", $lines)."\r\n";
    }
}
