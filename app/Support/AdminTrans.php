<?php

namespace App\Support;

/**
 * __() für Admin-Beschriftungen, das immer einen String liefert. Ein Label wie
 * "testserver" würde sonst die ganze Gruppendatei lang/xx/testserver.php zurückgeben.
 */
class AdminTrans
{
    public static function t(?string $text): string
    {
        if ($text === null || $text === '') {
            return (string) $text;
        }
        $t = __($text);

        return is_string($t) ? $t : $text;
    }
}
