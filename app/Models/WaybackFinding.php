<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WaybackFinding extends Model
{
    protected $fillable = ['site_id', 'page_id', 'rule', 'action', 'snippet'];

    public function site(): BelongsTo
    {
        return $this->belongsTo(WaybackSite::class, 'site_id');
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(WaybackPage::class, 'page_id');
    }
}
