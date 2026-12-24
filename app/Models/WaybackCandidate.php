<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WaybackCandidate extends Model
{
    protected $fillable = ['domain', 'category', 'sample_url', 'mentions', 'file_ids', 'status', 'first_capture', 'last_capture', 'years', 'site_id', 'note', 'checked_at'];

    protected $casts = ['file_ids' => 'array', 'checked_at' => 'datetime'];

    public function site(): BelongsTo
    {
        return $this->belongsTo(WaybackSite::class, 'site_id');
    }
}
