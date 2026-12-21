<?php

namespace App\Services;

/**
 * Maps a file's "game" value to the corresponding public asset folder(s)
 * for the 3D BSP viewer's standard-texture fallback pool.
 *
 * Mods wie TC:E oder ETF haben eigene Basis-Pakete, laufen aber auf ET:
 * ihr Pool kommt zuerst, danach der ET-Pool. Ein Pool-Ordner, der (noch)
 * nicht existiert, wird übersprungen.
 */
class GameAssetMapper
{
    /** Single source of truth - game string from files.game maps to folder chain (first wins) */
    private const MAP = [
        'ET'                => ['et-assets'],
        'ETFortress'        => ['etf-assets', 'et-assets'],
        'ET-Domination'     => ['et-assets'],
        'True Combat Elite' => ['tce-assets', 'et-assets'],
        'RtCW'              => ['rtcw-assets'],
        // 'ET Quake Wars' uses MegaTexture format - no Q3 BSP viewer support
        // 'Movies' are not maps
    ];

    public const DEFAULT_FOLDER = 'et-assets';

    /** Alle bekannten Pool-Ordner (für Import-Befehle). */
    public static function knownFolders(): array
    {
        return array_values(array_unique(array_merge(...array_values(self::MAP))));
    }

    /** @return array<int,string> vorhandene Pool-Ordner in Suchreihenfolge (leer = Spiel ohne Pool) */
    public static function foldersFor(?string $game): array
    {
        $chain = ($game === null || $game === '') ? [self::DEFAULT_FOLDER] : (self::MAP[$game] ?? []);
        if ($chain === []) {
            return [];
        }
        $existing = array_values(array_filter($chain, fn ($f) => is_dir(public_path($f))));

        return $existing ?: [end($chain)];
    }

    /** Erster (spezifischster) vorhandener Pool-Ordner. */
    public static function folderFor(?string $game): ?string
    {
        return self::foldersFor($game)[0] ?? null;
    }

    public static function urlFor(?string $game): ?string
    {
        $folder = self::folderFor($game);

        return $folder ? '/' . $folder : null;
    }

    /** URLs der Shader-Sammeldateien der Fallback-Pools (ohne den ersten), für den Viewer. */
    public static function fallbackShaderUrls(?string $game): array
    {
        return array_map(fn ($f) => '/' . $f . '/scripts/all_shaders.shader', array_slice(self::foldersFor($game), 1));
    }

    /**
     * Pfad im ersten Pool, der die Datei (gleicher Name, beliebige Bild-Endung) hat;
     * sonst im ersten Pool, in dem der Ordner existiert; sonst im ersten Pool.
     */
    public static function filesystemPath(?string $game, string $path): ?string
    {
        $path = ltrim($path, '/');
        if (str_contains($path, '..')) {
            return null;
        }
        $folders = self::foldersFor($game);
        if ($folders === []) {
            return null;
        }
        if (count($folders) === 1) {
            return public_path($folders[0] . '/' . $path);
        }

        $stem = preg_replace('/\.[^.\/]+$/', '', $path);
        foreach ($folders as $f) {
            $full = public_path($f . '/' . $path);
            if (is_file($full)) return $full;
            foreach (['jpg', 'jpeg', 'png', 'tga'] as $ext) {
                if (is_file(public_path($f . '/' . $stem . '.' . $ext))) return $full;
            }
        }
        foreach ($folders as $f) {
            $full = public_path($f . '/' . $path);
            if (is_dir(dirname($full))) return $full;
        }

        return public_path($folders[0] . '/' . $path);
    }

    /** All known games that have asset pool support */
    public static function supportedGames(): array
    {
        return array_keys(self::MAP);
    }
}
