<?php

namespace App\Support;

/** Name einer Map ohne Versionsangabe: "Falkenstein 1.0.9", "falkenstein_b2" und "Falkenstein Final" → "falkenstein". */
class VersionName
{
    /** Kürzere Namen sagen nichts aus */
    public const MIN = 3;

    /** Eine nackte Zahl am Ende zählt nicht als Version: "Railgun 2" ist eine andere Map als "Railgun". */
    private const SUFFIX = '/(?:^|[\s_]+)(?:'
        .'v? ?\d+(?:\.\d+)+[a-z]{0,3}\d{0,2}'                              // 1.0.9, v1.2b
        .'|v ?\d+[a-z]{0,3}'                                               // v2, v2a
        .'|(?:version|ver|beta|alpha|final|release|rc) ?\d+[a-z]{0,3}'     // beta 4, final2
        .'|[ab]\d{1,2}[a-z]{0,3}'                                          // b3, a1, b3fix
        .'|(?:version|ver|beta|alpha|final|fin|release|rc|fixed|fix)'
        .')$/';

    public static function base(?string $name): string
    {
        $name = mb_strtolower(trim((string) $name));
        $name = preg_replace('/\.(?:pk3|zip|rar|7z|bsp)$/', '', $name);
        $name = preg_replace(['/\^[^\s^]/', '/[^\p{L}\p{N}.]+/u', '/(?<!\d)\.|\.(?!\d)/'], ['', ' ', ' '], $name) ?? '';
        $name = trim(preg_replace('/\s+/', ' ', $name));
        do {
            $before = $name;
            $name = trim(preg_replace(self::SUFFIX, '', $name));
        } while ($name !== $before);

        return str_replace(' ', '', $name);
    }

    /**
     * Woran sich zwei Versionen erkennen: gleicher Titel, oder gleicher Mapname, wenn er auch im Titel steht
     * (sonst hinge jedes Map-Paket an der ersten Map darin).
     *
     * @return list<string>
     */
    public static function keys(?string $title, ?string $mapName): array
    {
        $keys = [self::base($title)];
        $map = self::base($mapName);
        $compact = preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower((string) $title)) ?? '';
        if ($map !== '' && str_contains($compact, $map)) {
            $keys[] = $map;
        }

        return array_values(array_unique(array_filter($keys, fn ($k) => mb_strlen($k) >= self::MIN)));
    }
}
