<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * „Könnten Versionen derselben Map sein“: offen (Vorschlag) oder abgelehnt (dismissed_at, wird nie wieder gezeigt).
 *
 * @property int $file_id
 * @property int $other_id
 * @property bool $by_uploader
 * @property-read File|null $file
 * @property-read File|null $other
 */
class FileVersionSuggestion extends Model
{
    protected $fillable = ['file_id', 'other_id', 'by_uploader', 'dismissed_at', 'dismissed_by'];

    protected function casts(): array
    {
        return ['file_id' => 'integer', 'other_id' => 'integer', 'by_uploader' => 'boolean', 'dismissed_at' => 'datetime'];
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    public function other(): BelongsTo
    {
        return $this->belongsTo(File::class, 'other_id');
    }
}
