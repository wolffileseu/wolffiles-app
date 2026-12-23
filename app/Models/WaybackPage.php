<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class WaybackPage extends Model
{
    protected $fillable = [
        'site_id', 'url_hash', 'host', 'path', 'original', 'timestamp', 'mime', 'digest', 'sha256', 'file_id',
        's3_key', 'size', 'title', 'status', 'attempts', 'error', 'scan_status', 'scanned_at',
    ];

    public function site(): BelongsTo
    {
        return $this->belongsTo(WaybackSite::class, 'site_id');
    }

    public function capturedAt(): Carbon
    {
        return Carbon::createFromFormat('YmdHis', str_pad($this->timestamp, 14, '0'));
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(\App\Models\File::class);
    }

    /** Download (Archiv, Mod, Map …) – wird mit Wolffiles-Dateien abgeglichen. */
    public function isDownload(): bool
    {
        return (bool) preg_match('/\.(zip|pk3|pk4|rar|7z|exe|msi|tar|gz|tgz|bz2|run|dmg|bin|ace|wad)$/i', parse_url($this->path, PHP_URL_PATH) ?: '')
            || preg_match('#^application/(zip|x-zip|x-rar|x-7z|octet-stream|x-msdownload|x-gzip|x-tar)#', (string) $this->mime);
    }

    public function isHtml(): bool
    {
        return str_contains((string) $this->mime, 'html');
    }

    /** Abruf-Reihenfolge: Wichtiges zuerst, Startseite, Styles, Bilder und Skripte (damit Seiten gleich richtig aussehen), dann Hauptseiten. */
    public function scopeCrawlOrder($query)
    {
        return $query->orderBy('low_priority')->orderBy('attempts')
            ->orderByRaw("CASE WHEN path IN ('/', '/index.html', '/index.htm', '/index.php') THEN 0 WHEN mime LIKE '%css%' OR path LIKE '%.css' THEN 1"
                . " WHEN mime LIKE 'image/%' OR LOWER(path) REGEXP '\\\\.(jpe?g|gif|png|bmp|ico|webp|svg)$' THEN 2 WHEN mime LIKE '%javascript%' OR path LIKE '%.js' THEN 3"
                . " WHEN mime LIKE '%html%' AND path NOT LIKE '/%/%' AND path NOT LIKE '%?%' THEN 4 WHEN mime LIKE '%html%' THEN 5 WHEN mime IS NULL THEN 5 ELSE 6 END")
            ->orderByRaw('length(path)')->orderBy('id');
    }
}
