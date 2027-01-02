<?php

namespace App\Filament\Concerns;

/**
 * Das Ergebnis der Virenprüfung nur speichern, wenn jemand es von Hand geändert hat.
 * Ein Schalter kennt kein „noch nicht geprüft“: Sonst macht jedes Speichern daraus „nicht sauber“,
 * und ein länger offenes Formular überschreibt das Ergebnis einer neueren Prüfung.
 */
trait KeepsScanResult
{
    /** @var array<string, mixed> So stand es im Formular, als es geöffnet wurde. */
    public array $scanShown = [];

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->scanShown = ['virus_clean' => (bool) ($data['virus_clean'] ?? false), 'virus_scan_result' => (string) ($data['virus_scan_result'] ?? '')];

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        foreach ($this->scanShown as $field => $shown) {
            if (array_key_exists($field, $data) && ($field === 'virus_clean' ? (bool) $data[$field] : (string) $data[$field]) === $shown) {
                unset($data[$field]);
            }
        }

        return $data;
    }
}
