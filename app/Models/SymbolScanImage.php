<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class SymbolScanImage extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['thumb', 'preview'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime', 'score' => 'float', 'geo_score' => 'float', 'clip_score' => 'float'];
    }

    public function occurrences(): HasMany
    {
        return $this->hasMany(SymbolScanOccurrence::class, 'image_id');
    }

    /** Markierung der Dateien neu berechnen: markiert, sobald eines ihrer Bilder als Symbol bestätigt ist. */
    public static function syncFileFlags(array $fileIds): void
    {
        $fileIds = array_values(array_unique(array_map('intval', $fileIds)));
        if (! $fileIds) return;

        foreach (array_chunk($fileIds, 500) as $chunk) {
            $flagged = DB::table('symbol_scan_occurrences as o')
                ->join('symbol_scan_images as i', 'i.id', '=', 'o.image_id')
                ->whereIn('o.file_id', $chunk)->where('i.status', 'flagged')
                ->distinct()->pluck('o.file_id')->all();

            DB::table('files')->whereIn('id', $chunk)->update(['has_historical_symbols' => false]);
            if ($flagged) {
                DB::table('files')->whereIn('id', $flagged)->update(['has_historical_symbols' => true]);
            }
        }
    }
}
