<?php

namespace App\Support;

/**
 * Mehrsprachige Texte aus Einstellungen: entweder ein String (alt, gilt als Deutsch)
 * oder ['de' => …, 'en' => …]. Reihenfolge: aktuelle Sprache → Englisch → Deutsch → erster Eintrag.
 */
class Localized
{
    public const LOCALES = ['de' => 'Deutsch', 'en' => 'English', 'fr' => 'Français', 'nl' => 'Nederlands', 'pl' => 'Polski', 'tr' => 'Türkçe'];

    public static function pick(mixed $value, ?string $locale = null): string
    {
        if (! is_array($value)) {
            return trim((string) $value);
        }
        $locale ??= app()->getLocale();
        foreach ([$locale, 'en', 'de'] as $l) {
            if (! empty($value[$l]) && is_string($value[$l]) && trim($value[$l]) !== '') {
                return trim($value[$l]);
            }
        }
        foreach ($value as $v) {
            if (is_string($v) && trim($v) !== '') {
                return trim($v);
            }
        }

        return '';
    }

    /** Alter String → ['de' => String], damit das Formular die Reiter füllen kann. */
    public static function normalize(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        return trim((string) $value) === '' ? [] : ['de' => (string) $value];
    }
}
