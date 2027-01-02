<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Wegpunkte einer Map, die auf eine Entscheidung warten. Der Inhalt liegt unter storage/app/omnibot/submissions/<id>.
 *
 * @property int $id
 * @property string $game
 * @property string $map
 * @property string $hash
 * @property string $kind new = Map bisher ohne Wegpunkte, update = andere Fassung, repair = ersetzt Kaputtes, local = lag nur auf dem Server
 * @property string $status pending, failed (freigegeben, aber nicht auf GitHub), published, rejected, invalid (Prüfung nicht bestanden)
 * @property array $files Liste aus name, sha, size
 * @property array $report Ergebnis der Prüfung
 * @property string|null $error
 * @property string|null $commit
 * @property-read File|null $file
 */
class OmnibotSubmission extends Model
{
    public const OPEN = ['pending', 'failed'];

    protected $fillable = ['game', 'map', 'hash', 'kind', 'status', 'file_id', 'files', 'report', 'error', 'commit', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['files' => 'array', 'report' => 'array', 'file_id' => 'integer', 'decided_at' => 'datetime'];
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    public function folder(): string
    {
        return "submissions/{$this->id}";
    }
}
