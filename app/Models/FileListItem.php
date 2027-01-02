<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $file_list_id
 * @property int|null $file_id leer, wenn die Datei gelöscht wurde
 * @property int $position
 * @property string|null $note
 * @property \Carbon\Carbon|null $created_at
 * @property-read File|null $file
 */
class FileListItem extends Model
{
    protected $fillable = ['file_id', 'position', 'note'];

    protected function casts(): array
    {
        return ['file_id' => 'integer', 'position' => 'integer'];
    }

    /** @return BelongsTo<File, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    public function isAvailable(): bool
    {
        return $this->file?->status === 'approved' && $this->file->deleted_at === null;
    }
}
