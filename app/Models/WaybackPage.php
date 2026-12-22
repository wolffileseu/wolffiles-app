<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class WaybackPage extends Model
{
    protected $fillable = [
        'site_id', 'url_hash', 'host', 'path', 'original', 'timestamp', 'mime', 'digest',
        's3_key', 'size', 'title', 'status', 'attempts', 'error',
    ];

    public function site(): BelongsTo
    {
        return $this->belongsTo(WaybackSite::class, 'site_id');
    }

    public function capturedAt(): Carbon
    {
        return Carbon::createFromFormat('YmdHis', str_pad($this->timestamp, 14, '0'));
    }

    public function isHtml(): bool
    {
        return str_contains((string) $this->mime, 'html');
    }
}
