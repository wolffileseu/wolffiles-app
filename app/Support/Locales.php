<?php

namespace App\Support;

/** Sprachen der Website und wann eine Anfrage von einer Suchmaschine kommt. */
class Locales
{
    /** Hauptsprache: Adressen ohne ?lang= */
    public const MAIN = 'en';

    /** @var list<string>|null */
    private static ?array $site = null;

    /** Sprachen mit eigenen Texten; die übrigen aus config/languages.php zeigen Englisch. @return list<string> */
    public static function site(): array
    {
        return self::$site ??= array_values(array_filter(array_keys(config('languages', ['en' => []])), fn ($l) => is_dir(lang_path($l))));
    }

    /** Gewünschte Sprache aus der Adresse (?lang=), nur wenn es sie gibt. */
    public static function fromUrl(): ?string
    {
        $lang = request()->query('lang') ?? request()->query('locale');

        return is_string($lang) && in_array($lang, self::site(), true) ? $lang : null;
    }

    /** Suchmaschinen und Link-Vorschauen: Sie bekommen je Adresse immer dieselbe Sprache. */
    // „CUBOT“ ist ein Telefon
    public static function isCrawler(?string $userAgent): bool
    {
        return preg_match('/(?<!cu)bot\b|crawl|spider|slurp|facebookexternalhit|mediapartners|google-inspectiontool|bingpreview|lighthouse/i', (string) $userAgent) === 1;
    }
}
