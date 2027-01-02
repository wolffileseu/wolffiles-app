<?php

namespace App\Support;

use ZipArchive;

/**
 * Passt der Inhalt einer Datei zu ihrer Endung? Gelesen werden nur die ersten 64 KB
 * (bei Office-Dateien das Verzeichnis des Archivs), nie die ganze Datei.
 */
class PmFileType
{
    /** Diese und nur diese zeigt der Browser als Vorschau. */
    public const PREVIEW = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    private const IMAGES = [
        'jpg' => IMAGETYPE_JPEG, 'jpeg' => IMAGETYPE_JPEG, 'png' => IMAGETYPE_PNG,
        'gif' => IMAGETYPE_GIF, 'webp' => IMAGETYPE_WEBP, 'bmp' => IMAGETYPE_BMP,
    ];

    private const OOXML = [
        'docx' => ['word', 'document.xml', 'wordprocessingml.document'],
        'xlsx' => ['xl', 'workbook.xml', 'spreadsheetml.sheet'],
        'pptx' => ['ppt', 'presentation.xml', 'presentationml.presentation'],
    ];

    private const ODF = ['odt' => 'text', 'ods' => 'spreadsheet', 'odp' => 'presentation'];

    private const OLE = ['doc' => 'application/msword', 'xls' => 'application/vnd.ms-excel', 'ppt' => 'application/vnd.ms-powerpoint'];

    /** Endung in Kleinbuchstaben, wenn sie erlaubt ist. */
    public static function extension(string $name): ?string
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        return in_array($extension, self::allowed(), true) ? $extension : null;
    }

    /** @return list<string> */
    public static function allowed(): array
    {
        return array_merge(...array_values(config('pm.attachment_types')));
    }

    /** Typ nach Inhalt und Endung; null = der Inhalt passt nicht. Was der Browser behauptet, zählt nicht. */
    public static function mime(string $path, string $extension): ?string
    {
        $head = (string) file_get_contents($path, false, null, 0, 65536);

        if (isset(self::IMAGES[$extension])) {
            return (@getimagesize($path)[2] ?? null) === self::IMAGES[$extension] ? image_type_to_mime_type(self::IMAGES[$extension]) : null;
        }
        if (isset(self::OOXML[$extension])) {
            return self::ooxml($path, ...self::OOXML[$extension]);
        }
        if (isset(self::ODF[$extension])) {
            return self::odf($path, self::ODF[$extension]);
        }
        if (isset(self::OLE[$extension])) {
            // Auch Installationspakete (msi) sind solche Container
            return str_starts_with($head, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") && ! str_contains((string) @mime_content_type($path), 'msi')
                ? self::OLE[$extension] : null;
        }

        return match ($extension) {
            'pdf' => str_contains(substr($head, 0, 1024), '%PDF-') && ! self::markup($head) ? 'application/pdf' : null,
            'rtf' => str_starts_with($head, '{\rtf') ? 'application/rtf' : null,
            'zip', 'pk3' => str_starts_with($head, "PK\x03\x04") || str_starts_with($head, "PK\x05\x06") ? 'application/zip' : null,
            '7z' => str_starts_with($head, "7z\xBC\xAF\x27\x1C") ? 'application/x-7z-compressed' : null,
            'rar' => str_starts_with($head, "Rar!\x1A\x07") ? 'application/vnd.rar' : null,
            'wav' => str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WAVE' ? 'audio/wav' : null,
            'ogg' => str_starts_with($head, 'OggS') ? 'audio/ogg' : null,
            'bsp' => str_starts_with($head, 'IBSP') ? 'application/octet-stream' : null,
            'tga' => self::tga($head) ? 'image/x-tga' : null,
            'dm_82', 'dm_83', 'dm_84' => self::demo($head) ? 'application/octet-stream' : null,
            'way' => self::waypoints($head, (int) filesize($path)) ? 'application/octet-stream' : null,
            'txt', 'log', 'cfg', 'csv', 'gm', 'lua', 'map', 'script', 'shader', 'arena' => self::text($head) ? 'text/plain' : null,
            default => null,
        };
    }

    private static function text(string $head): bool
    {
        if (str_starts_with($head, "\xFF\xFE") || str_starts_with($head, "\xFE\xFF")) {
            $head = (string) mb_convert_encoding(substr($head, 0, 4096), 'UTF-8', 'UTF-16');
        }

        return ! str_contains($head, "\0") && ! str_starts_with($head, '%PDF-') && ! str_starts_with($head, '{\rtf') && ! self::markup($head);
    }

    /** Beginnt wie eine Webseite, ein SVG oder ein PHP-Skript. Mitten im Text ist das nur Text. */
    private static function markup(string $head): bool
    {
        return (bool) preg_match('/^(?:\xEF\xBB\xBF)?\s*(?:<!--.*?-->\s*)*<(?:!doctype|html|head|body|svg|script|iframe|\?)/is', substr($head, 0, 4096));
    }

    /** Kein Kennzeichen am Anfang, darum muss der Kopf stimmig sein. */
    private static function tga(string $head): bool
    {
        if (strlen($head) < 18) {
            return false;
        }
        $h = unpack('Cid/Cmap/Ctype/x5/x4/vwidth/vheight/Cdepth', $head);

        return $h['map'] <= 1 && in_array($h['type'], [1, 2, 3, 9, 10, 11], true)
            && $h['width'] && $h['height'] && in_array($h['depth'], [8, 15, 16, 24, 32], true);
    }

    /** Eine Demo beginnt mit Nummer und Länge der ersten Nachricht (höchstens 32 KB, MAX_MSGLEN). */
    private static function demo(string $head): bool
    {
        if (strlen($head) < 12) {
            return false;
        }
        $length = unpack('V', $head, 4)[1];

        return $length > 0 && $length <= 0x8000;
    }

    /** Omni-Bot: Version (1 Byte), Zahl der Wegpunkte (4 Byte), 32 Byte Kommentar, dann mindestens 20 Byte je Wegpunkt. */
    private static function waypoints(string $head, int $size): bool
    {
        if (strlen($head) < 37) {
            return false;
        }
        $h = unpack('Cversion/Vcount', $head);

        return $h['version'] >= 1 && $h['version'] <= 20 && $size >= $h['count'] * 20;
    }

    private static function ooxml(string $path, string $folder, string $main, string $type): ?string
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return null;
        }
        // Mit Makros hieße die Datei docm, xlsm oder pptm
        $ok = $zip->locateName('[Content_Types].xml') !== false && $zip->locateName("{$folder}/{$main}") !== false
            && $zip->locateName("{$folder}/vbaProject.bin") === false;
        $zip->close();

        return $ok ? "application/vnd.openxmlformats-officedocument.{$type}" : null;
    }

    private static function odf(string $path, string $type): ?string
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return null;
        }
        $mime = "application/vnd.oasis.opendocument.{$type}";
        $ok = $zip->getFromName('mimetype', 100) === $mime;
        $zip->close();

        return $ok ? $mime : null;
    }
}
