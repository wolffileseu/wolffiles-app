<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SymbolScanOccurrence extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    public function image(): BelongsTo
    {
        return $this->belongsTo(SymbolScanImage::class, 'image_id');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }
}
