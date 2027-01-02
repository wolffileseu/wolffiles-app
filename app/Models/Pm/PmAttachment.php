<?php

namespace App\Models\Pm;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Support\PmFileType;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;

/**
 * @property int $id
 * @property int $message_id
 * @property int|null $user_id
 * @property string|null $sha256
 * @property string $scan_status
 * @property string|null $scan_result
 * @property Carbon|null $scanned_at
 * @property Carbon|null $created_at
 * @property string $storage_disk
 * @property string $storage_path
 * @property string $original_filename
 * @property string $mime_type
 * @property int $file_size_bytes
 * @property int|null $width
 * @property int|null $height
 * @property Carbon $uploaded_at
 * @property Carbon|null $purged_at
 */
class PmAttachment extends Model
{
    public const WAITING   = "waiting";
    public const CLEAN     = "clean";
    public const INFECTED  = "infected";
    public const UNCHECKED = "unchecked";

    /** So lange darf die Prüfung dauern, bevor sie als ausgefallen gilt. */
    public const WAITING_MINUTES = 15;

    protected $table = "pm_message_attachments";

    protected $hidden = ["storage_disk", "storage_path"];

    protected $fillable = [
        "message_id",
        "user_id",
        "storage_disk",
        "storage_path",
        "sha256",
        "scan_status",
        "scan_result",
        "scanned_at",
        "original_filename",
        "mime_type",
        "file_size_bytes",
        "width",
        "height",
        "uploaded_at",
        "purged_at",
    ];

    protected $casts = [
        "uploaded_at"     => "datetime",
        "purged_at"       => "datetime",
        "scanned_at"      => "datetime",
        "user_id"         => "integer",
        "file_size_bytes" => "integer",
        "width"           => "integer",
        "height"          => "integer",
    ];

    public function message(): BelongsTo
    {
        return $this->belongsTo(PmMessage::class, "message_id");
    }

    public function scopeNotPurged(Builder $query): Builder
    {
        return $query->whereNull("purged_at");
    }

    public function isPurged(): bool
    {
        return $this->purged_at !== null;
    }

    /**
     * Zustand für die Anzeige. Hängt die Prüfung (Warteschlange steht), wird aus „wartet“ nach einer Weile
     * „nicht geprüft“: eine gesperrte Datei hat so immer einen sichtbaren Grund.
     */
    public function state(): string
    {
        return match (true) {
            $this->isPurged() => "purged",
            $this->scan_status === self::CLEAN => "clean",
            $this->scan_status === self::INFECTED => "infected",
            $this->scan_status === self::WAITING && $this->created_at?->gt(now()->subMinutes(self::WAITING_MINUTES)) => "waiting",
            default => "unchecked",
        };
    }

    /** Empfänger erst nach sauberer Prüfung, der Absender seine eigene Datei auch vorher, Infiziertes niemand. */
    public function downloadableBy(?int $userId): bool
    {
        return match ($this->state()) {
            "clean" => true,
            "waiting", "unchecked" => $userId !== null && $this->user_id === $userId,
            default => false,
        };
    }

    /** Vorschau im Browser: nur geprüfte, echte Rasterbilder in vernünftiger Größe. */
    public function hasPreview(): bool
    {
        return $this->state() === "clean" && in_array($this->mime_type, PmFileType::PREVIEW, true)
            && $this->file_size_bytes <= config("pm.preview_max_mb") * 1024 ** 2
            && $this->width * $this->height <= config("pm.preview_max_megapixels") * 1_000_000;
    }

    public function sizeForHumans(): string
    {
        return Number::fileSize($this->file_size_bytes, maxPrecision: 1);
    }

    /** Für Beweis-Kopien und Meldungen: Angaben zur Datei, nie der Inhalt. */
    public function evidence(): array
    {
        return [
            "id"          => $this->id,
            "name"        => $this->original_filename,
            "mime_type"   => $this->mime_type,
            "size_bytes"  => $this->file_size_bytes,
            "sha256"      => $this->sha256,
            "virus_scan"  => $this->state(),
            "scan_result" => $this->scan_result,
            "uploaded_at" => $this->uploaded_at?->toIso8601String(),
            "purged_at"   => $this->purged_at?->toIso8601String(),
        ];
    }

    /** Datei löschen und den Namen vergessen, er kann so privat sein wie der Text. Größe und Prüfsumme bleiben. */
    public function purge(): void
    {
        Storage::disk($this->storage_disk)->delete($this->storage_path);
        $this->update(["purged_at" => now(), "original_filename" => ""]);
    }
}
