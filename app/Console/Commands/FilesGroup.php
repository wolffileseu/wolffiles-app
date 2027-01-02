<?php

namespace App\Console\Commands;

use App\Support\FileFamily;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Fasst Versionen derselben Map zusammen (eine Karte in den Listen, alle Downloads auf einer Seite).
 * Bestehendes bleibt: Verschiedene Familien werden nie verbunden, und die Spitze wechselt nur zu einer neu dazugekommenen Datei.
 *
 * Liste (JSON): [[neueste, ältere, noch ältere], …] mit Datei-Nummern
 */
class FilesGroup extends Command
{
    protected $signature = 'files:group
        {list : Pfad zur JSON-Datei}
        {--backup= : Datei für die alten Werte (Pflicht beim Schreiben, darf noch nicht existieren)}
        {--dry-run : Nur zählen, nichts ändern}';

    protected $description = 'Versionen derselben Map aus einer Liste zusammenfassen';

    public function handle(): int
    {
        $groups = json_decode((string) @file_get_contents($this->argument('list')), true);
        if (! is_array($groups) || ! array_is_list($groups)) {
            $this->error('Liste nicht lesbar.');

            return self::FAILURE;
        }
        $dry = (bool) $this->option('dry-run');
        $backup = (string) $this->option('backup');
        if (! $dry && ($backup === '' || file_exists($backup))) {
            $this->error('--backup=<neue Datei> fehlt oder existiert schon.');

            return self::FAILURE;
        }

        $plan = $old = $taken = [];
        $skipped = 0;
        foreach ($groups as $i => $ids) {
            $members = [];
            $newest = 0;
            $problem = $this->check($ids, $taken, $members, $newest);
            if ($problem !== null) {
                $skipped++;
                $this->warn('Gruppe '.($i + 1).": {$problem}");

                continue;
            }
            $taken += array_fill_keys(array_column($members, 'id'), true);
            if (array_unique(array_column($members, 'family_id')) !== [$newest]) {
                $plan[] = [$newest, $ids];
                array_push($old, ...$members);
            }
        }

        if (! $dry && $plan) {
            if (file_put_contents($backup, json_encode($old)) === false) {
                $this->error('Sicherung nicht schreibbar, nichts geändert.');

                return self::FAILURE;
            }
            DB::transaction(function () use ($plan) {
                foreach ($plan as [$newest, $ids]) {
                    FileFamily::join($newest, $ids);
                }
            });
        }

        $this->info(($dry ? 'Probelauf: ' : 'Zusammengefasst: ').count($plan).' Gruppen, '.count($old).' Dateien');
        $this->line("  übersprungen: {$skipped}");

        return self::SUCCESS;
    }

    /** Grund zum Überspringen oder null; liefert dann alle Betroffenen und die künftige Spitze. */
    private function check(mixed $ids, array $taken, array &$members, int &$newest): ?string
    {
        if (! is_array($ids) || ! array_is_list($ids) || array_filter($ids, fn ($id) => ! is_int($id) || $id < 1)
            || count($ids) < 2 || count(array_unique($ids)) !== count($ids)) {
            return 'ungültig';
        }
        $members = FileFamily::members($ids)->map(fn ($f) => ['id' => (int) $f->id, 'family_id' => $f->family_id === null ? null : (int) $f->family_id])->all();
        $family = array_column($members, 'family_id', 'id');
        if ($missing = array_diff($ids, array_keys($family))) {
            return 'unbekannte Datei '.implode(', ', $missing);
        }
        if (array_intersect_key($family, $taken)) {
            return 'Datei steht schon in einer anderen Gruppe der Liste';
        }
        $families = array_unique(array_filter($family));
        if (count($families) > 1) {
            return 'gehört schon zu verschiedenen Familien';
        }
        $newest = $families && $family[$ids[0]] !== null ? (int) reset($families) : $ids[0];

        return null;
    }
}
