<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * @property string|null $thumb       Vorschaubild (JPEG)
 * @property string|null $preview     großes Bild (JPEG)
 * @property string|null $fingerprint siehe SymbolGroups
 * @property int|null $group_id       erstes Bild des Stapels
 */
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

    /**
     * Markierung der Dateien neu berechnen: markiert, sobald eines ihrer Bilder als Symbol bestätigt ist.
     * Erst die Dateien sperren, dann lesen: entscheiden zwei Admins gleichzeitig, sieht der zweite die Entscheidung des ersten.
     * Deshalb nie innerhalb der Transaktion aufrufen, die entscheidet.
     */
    public static function syncFileFlags(array $fileIds): void
    {
        $fileIds = array_values(array_unique(array_map('intval', $fileIds)));
        sort($fileIds);

        foreach (array_chunk($fileIds, 500) as $chunk) {
            DB::transaction(function () use ($chunk) {
                $marked = DB::table('files')->whereIn('id', $chunk)->orderBy('id')->lockForUpdate()->pluck('has_historical_symbols', 'id');
                $flagged = DB::table('symbol_scan_occurrences as o')
                    ->join('symbol_scan_images as i', 'i.id', '=', 'o.image_id')
                    ->whereIn('o.file_id', $chunk)->where('i.status', 'flagged')
                    ->distinct()->pluck('o.file_id')->flip();

                // Nur schreiben, was sich ändert
                foreach ([true, false] as $flag) {
                    $change = $marked->filter(fn ($now, $id) => (bool) $now !== $flag && $flagged->has($id) === $flag)->keys()->all();
                    if ($change) {
                        DB::table('files')->whereIn('id', $change)->update(['has_historical_symbols' => $flag]);
                    }
                }
            }, 3);
        }
    }
}
