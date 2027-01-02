<?php

namespace App\Models;

use App\Models\Concerns\HasFixedSlug;
use App\Models\Concerns\HasReactions;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use App\Models\Tracker\TrackerMap;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Sluggable\SlugOptions;

/**
 * @property \Carbon\Carbon|null $published_at
 * @property \Carbon\Carbon|null $content_updated_at
 * @property \Carbon\Carbon|null $youtube_published_at
 * @property int $id
 * @property string $title
 * @property string $slug
 * @property string|null $path
 * @property string|null $thumbnail_path
 * @property string|null $status
 * @property string|null $original_author
 * @property string|null $filename
 */
/**
 * @property-read Collection|Tag[] $tags
 * @property-read Category|null $category
 * @property-read User|null $user
 * @property-read Collection|FileScreenshot[] $screenshots
 */
class File extends Model
{
    use HasFactory, HasReactions, HasFixedSlug;

    protected $table = 'files';

    /** Gleich für alle Versionen derselben Map, sonst die eigene Nummer (SQL). */
    public const FAMILY_KEY = 'COALESCE(files.family_id, files.id)';

    /** Spielarten von Maps und ihr Zeichen; Namen stehen in messages.map_type_* */
    public const MAP_TYPES = [
        'objective' => '🎯', 'ctf' => '🚩', 'tdm' => '⚔️', 'dm' => '💀', 'lms' => '🛡️', 'trickjump' => '🤸', 'hns' => '🙈',
        'sniper' => '🔭', 'panzer' => '🚀', 'frag' => '💥', 'fun' => '🎉', 'race' => '🏁', 'sp' => '👤', 'coop' => '🤝',
    ];

    /** Kategorien mit Maps (Slugs) */
    public const MAP_CATEGORIES = ['maps', 'rtcw-maps-mp', 'rtcw-maps-sp', 'maps-1', 'etfortress-maps', 'et-quake-wars-maps', 'et-domination-maps'];

    protected $fillable = [
        'user_id', 'category_id', 'reviewed_by', 'title', 'slug',
        'description', 'description_html', 'title_translations',
        'description_translations', 'notice_translations', 'file_path', 'file_name',
        'file_extension', 'file_size', 'file_hash', 'mime_type',
        'map_name', 'game', 'mod_compatibility', 'version',
        'released', 'released_approx', 'objectives', 'map_type', 'youtube_id',
        'original_author', 'readme_content', 'readme_path', 'readme_locked', 'extracted_metadata',
        'status', 'rejection_reason', 'reviewed_at', 'published_at',
        'download_count', 'view_count', 'average_rating', 'rating_count',
        'is_featured', 'featured_at', 'featured_label',
        'virus_scanned', 'virus_clean', 'virus_scan_result',
        'bsp_path', 'fastdownload_path', 'fastdownload_available',
        'playable_path', 'playable_mime', 'playable_size',
        'playable_duration_seconds', 'playable_codec',
        'playable_status', 'playable_error', 'playable_processed_at',
    ];

    /** Felder, die auf der Dateiseite stehen: Ändert sich eins davon, ist die Seite neu (siehe content_updated_at). */
    private const PAGE_FIELDS = ['title', 'description', 'description_html', 'version', 'original_author', 'map_name', 'map_type', 'game',
        'category_id', 'released', 'objectives', 'youtube_id', 'readme_content', 'notice_translations', 'file_path', 'file_name', 'file_size'];

    protected static function booted(): void
    {
        static::updating(function (File $file) {
            if ($file->isDirty(self::PAGE_FIELDS)) {
                $file->content_updated_at = now();
            }
            if ($file->isDirty('youtube_id')) {
                $file->youtube_published_at = null; // gehörte zum alten Video, youtube:sync holt das neue
            }
        });
    }

    /** Wann sich die Seite zuletzt wirklich geändert hat; null, wenn kein Datum bekannt ist. */
    public function contentDate(): ?\Carbon\Carbon
    {
        return collect([$this->published_at ?? $this->created_at, $this->content_updated_at])->filter()->max();
    }

    protected function casts(): array
    {
        return [
            'content_updated_at' => 'datetime',
            'youtube_published_at' => 'datetime',
            'title_translations' => 'array',
            'description_translations' => 'array',
            'notice_translations' => 'array',
            'extracted_metadata' => 'array',
            'readme_locked' => 'boolean',
            'released_approx' => 'boolean',
            'family_id' => 'integer',
            'objectives' => 'array',
            'mod_compatibility' => 'array',
            'fastdownload_available' => 'boolean',
            'file_size' => 'integer',
            'download_count' => 'integer',
            'view_count' => 'integer',
            'average_rating' => 'decimal:2',
            'rating_count' => 'integer',
            'is_featured' => 'boolean',
            'virus_scanned' => 'boolean',
            'virus_clean' => 'boolean',
            'reviewed_at' => 'datetime',
            'published_at' => 'datetime',
            'featured_at' => 'datetime',
            'playable_processed_at' => 'datetime',
            'playable_size' => 'integer',
            'playable_duration_seconds' => 'integer',
        ];
    }

    /** Hinweis der Redaktion in der aktuellen Sprache (Rückfall: Englisch, dann Deutsch), oder null. */
    public function notice(): ?string
    {
        return self::pickNotice($this->notice_translations ?? [], app()->getLocale());
    }

    public static function pickNotice(array $n, string $locale): ?string
    {
        foreach ([$locale, 'en', 'de'] as $locale) {
            if (filled($n[$locale] ?? null)) {
                return $n[$locale];
            }
        }

        return null;
    }

    /** Kennung aus einer YouTube-Adresse oder der Kennung selbst; null, wenn es keine ist. */
    public static function youtubeIdFrom(?string $value): ?string
    {
        $value = trim((string) $value);
        if (preg_match('/^[\w-]{11}$/D', $value)) {
            return $value;
        }

        return preg_match('~^https?://(?:(?:www|m)\.)?(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/|live/)|youtu\.be/)([\w-]{11})(?![\w-])~i', $value, $m) ? $m[1] : null;
    }

    /** Steht im Autorenfeld kein echter Name? */
    public static function authorIsUnknown(?string $author): bool
    {
        return in_array(mb_strtolower(trim((string) $author)), ['', '?', '-', 'unknown', 'unbekannt', 'n/a'], true);
    }

    /** "2004-05-17" → "17.05.2004", "2004-05" → "05.2004", "2004" → "2004"; null, wenn es kein Datum ist. */
    public static function formatReleased(?string $date): ?string
    {
        if (! preg_match('/^(\d{4})(?:-(\d{2})(?:-(\d{2}))?)?$/D', (string) $date, $m)
            || ! checkdate((int) ($m[2] ?? 1), (int) ($m[3] ?? 1), (int) $m[1])) {
            return null;
        }

        return implode('.', array_reverse(array_slice($m, 1)));
    }

    /** Nur Achsen-, Alliierten- und gemeinsame Ziele mit Text; null, wenn nichts übrig bleibt. */
    public static function cleanObjectives(mixed $goals): ?array
    {
        $out = [];
        foreach (['axis', 'allies', 'goals'] as $side) {
            $list = is_array($goals) && is_array($goals[$side] ?? null) ? $goals[$side] : [];
            $list = array_values(array_filter(array_map(fn ($g) => is_string($g) ? trim($g) : '', $list), fn ($g) => $g !== ''));
            if ($list) {
                $out[$side] = $list;
            }
        }

        return $out ?: null;
    }

    /** Spielziele in der aktuellen Sprache (Rückfall: Englisch, dann Deutsch), oder null. */
    public function objectivesFor(string $locale): ?array
    {
        foreach ([$locale, 'en', 'de'] as $l) {
            if ($goals = self::cleanObjectives($this->objectives[$l] ?? null)) {
                return $goals;
            }
        }

        return null;
    }

    /** Vorsilben der Spielziele („Primary Objective: …“); Namen stehen in messages.objective_* */
    private const OBJECTIVE_KINDS = ['primary', 'secondary', 'tertiary', 'main', 'optional', 'first', 'final'];

    /**
     * Trennt „Primary Objective: Text“ in Art und Text, auch mit der übersetzten Vorsilbe.
     * Art ist null ohne Vorsilbe, '' bei einem einfachen „Objective:“.
     *
     * @return array{?string, string}
     */
    public static function splitObjective(string $line, ?string $locale = null): array
    {
        $line = trim($line);
        if (preg_match('/^((?:primary|secondary|main|tertiary|optional|first|final)?)\s*objectives?\s*:\s*(.*)$/isuD', $line, $m)) {
            return [strtolower($m[1]), $m[2]];
        }
        foreach ($locale === null ? [] : ['', ...self::OBJECTIVE_KINDS] as $kind) {
            $label = self::objectiveLabel($kind, $locale).':';
            if (mb_stripos($line, $label) === 0) {
                return [$kind, trim(mb_substr($line, mb_strlen($label)))];
            }
        }

        return [null, $line];
    }

    /** „Hauptziel“, „Nebenziel“, … in der gewünschten Sprache. */
    public static function objectiveLabel(string $kind, ?string $locale = null): string
    {
        return __('messages.objective_'.($kind === '' ? 'plain' : $kind), [], $locale);
    }

    public function getFilenameAttribute(): ?string
    {
        return $this->attributes['file_name'] ?? null;
    }

    public function getSlugOptions(): SlugOptions
    {
        // Vor der Freigabe kennt noch niemand die Adresse: Ein berichtigter Titel gilt auch für sie
        if ($this->exists && $this->getOriginal('status') !== 'approved' && $this->isDirty('title')) {
            return SlugOptions::create()->generateSlugsFrom('title')->saveSlugsTo('slug');
        }

        return $this->fixedSlug('title');
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** Eintrag und alles, was daran hängt, ganz oder gar nicht; gespeicherte Dateien räumt der FileObserver danach weg. */
    public function delete(): ?bool
    {
        return DB::transaction(fn () => parent::delete());
    }

    // Relationships
    public function user(): BelongsTo { return $this->belongsTo(User::class)->withTrashed(); }
    public function category(): BelongsTo { return $this->belongsTo(Category::class); }

    /** Spiel für den Testserver: 'et' (ET-Maps), 'rtcw' (RtCW-Multiplayer-Maps) oder null. */
    public function testserverGame(): ?string
    {
        $cat = $this->category?->slug;
        $parent = $this->category?->parent?->slug;
        if ($cat === 'maps' && $parent === 'et') return 'et';
        if ($cat === 'rtcw-maps-mp' && $parent === 'rtcw') return 'rtcw';

        return null;
    }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function screenshots(): HasMany { return $this->hasMany(FileScreenshot::class)->orderBy('sort_order'); }
    public function primaryScreenshot() { return $this->hasOne(FileScreenshot::class)->where('is_primary', true); }
    public function versions(): HasMany { return $this->hasMany(FileVersion::class)->orderByDesc('created_at'); }

    /** Alle sichtbaren Versionen dieser Map samt dieser Datei, neueste zuerst (siehe FileFamily). */
    public function familyMembers(): HasMany
    {
        return $this->hasMany(File::class, 'family_id', 'family_id')
            ->where('status', 'approved')->whereNull('deleted_at')->orderByRaw(self::versionOrder());
    }

    /**
     * Versionen für die Anzeige; leer, wenn es nur diese eine gibt.
     *
     * @return Collection<int, File>
     */
    public function familyVersions(): Collection
    {
        $all = $this->family_id ? $this->familyMembers : new Collection;

        return $all->count() > 1 ? $all : new Collection;
    }

    /** Die Datei, deren YouTube-Video gezeigt wird: sie selbst, sonst die neueste andere sichtbare Version mit Video; null ohne Video. */
    public function videoFile(): ?File
    {
        if (self::youtubeIdFrom($this->youtube_id) !== null) {
            return $this;
        }

        return $this->family_id ? $this->familyMembers->first(fn (File $f) => self::youtubeIdFrom($f->youtube_id) !== null) : null;
    }

    /** Die Version, die in den Listen steht; ohne weitere Versionen die Datei selbst. */
    public function familyHead(): File
    {
        return ($this->family_id ? $this->familyMembers->first() : null) ?? $this;
    }

    /** Neueste zuerst: die festgelegte Spitze, dann nach Erscheinung, dann nach Upload. */
    public static function versionOrder(string $table = 'files'): string
    {
        return "CASE WHEN {$table}.id = {$table}.family_id THEN 0 ELSE 1 END, CASE WHEN {$table}.released IS NULL THEN 1 ELSE 0 END, {$table}.released DESC, {$table}.id DESC";
    }

    /** Offene Vorschläge „neue Version von …“, der des Hochladers zuerst (siehe VersionSuggestions). */
    public function versionSuggestions(): HasMany
    {
        return $this->hasMany(FileVersionSuggestion::class)->whereNull('dismissed_at')->orderByDesc('by_uploader')->orderByDesc('other_id');
    }

    /** Der Vorschlag für den Admin; null, wenn er erledigt ist oder die andere Datei nicht (mehr) sichtbar ist. */
    public function versionSuggestion(): ?FileVersionSuggestion
    {
        return $this->status === 'rejected' ? null : $this->versionSuggestions->first(fn (FileVersionSuggestion $s) => $s->other?->status === 'approved'
            && ($this->family_id === null || $this->family_id !== $s->other->family_id));
    }

    public function ratings(): HasMany { return $this->hasMany(Rating::class); }
    public function comments(): MorphMany { return $this->morphMany(Comment::class, 'commentable')->whereNull('parent_id'); }
    public function allComments(): MorphMany { return $this->morphMany(Comment::class, 'commentable'); }
    public function tags(): MorphToMany { return $this->morphToMany(Tag::class, 'taggable'); }
    public function downloads(): HasMany { return $this->hasMany(Download::class); }
    public function downloadLogs(): HasMany { return $this->hasMany(Download::class); }
    public function favorites(): HasMany { return $this->hasMany(Favorite::class); }
    public function trackerMaps(): HasMany { return $this->hasMany(TrackerMap::class); }
    public function reports(): MorphMany { return $this->morphMany(Report::class, 'reportable'); }

    // Scopes
    public function scopeApproved($query) { return $query->where('status', 'approved'); }

    /**
     * Freigegebene Dateien, je Map nur die neueste. Ist die Spitze gesperrt oder gelöscht, rückt die nächste Version nach.
     * Die Nachrücker kommen aus einer eigenen kleinen Abfrage: eine Unterabfrage je Zeile hat die Website auf MariaDB 10.5 lahmgelegt.
     */
    public function scopeFamilyHeads($query)
    {
        $successors = self::familySuccessors();

        return $query->where('files.status', 'approved')->where(fn ($q) => $q->whereNull('files.family_id')
            ->orWhere(fn ($q) => $q->whereColumn('files.id', 'files.family_id')->whereNull('files.deleted_at'))
            ->when($successors, fn ($q) => $q->orWhereIn('files.id', array_values($successors))));
    }

    /** Dateien mit Video, auch wenn nur eine andere sichtbare Version eins hat. Die Familien kommen aus einer eigenen kleinen Abfrage. */
    public function scopeWithVideo($query)
    {
        $families = DB::table('files')->where('youtube_id', '!=', '')->whereNotNull('family_id')
            ->where('status', 'approved')->whereNull('deleted_at')->distinct()->pluck('family_id');

        return $query->where(fn ($q) => $q->where('files.youtube_id', '!=', '')
            ->when($families->isNotEmpty(), fn ($q) => $q->orWhereIn('files.family_id', $families)));
    }

    /** SQL: Nummer der Datei, die für diese Datei in den Listen steht (sie selbst oder die neueste sichtbare Version). */
    public static function headIdSql(): string
    {
        $cases = '';
        foreach (self::familySuccessors() as $family => $id) {
            $cases .= sprintf(' WHEN %d THEN %d', $family, $id);
        }

        return $cases === '' ? self::FAMILY_KEY : "CASE files.family_id{$cases} ELSE ".self::FAMILY_KEY.' END';
    }

    /** Je Familie ohne sichtbare Spitze die neueste sichtbare Version: [family_id => id]. */
    private static function familySuccessors(): array
    {
        // Erst die wenigen Familien ohne sichtbare Spitze, meistens keine; früher wurden dafür alle Versionen gelesen
        $headless = DB::query()->fromSub(DB::table('files')->whereNotNull('family_id')->distinct()->select('family_id'), 'f')
            ->leftJoin('files as head', fn ($join) => $join->on('head.id', '=', 'f.family_id')
                ->where('head.status', 'approved')->whereNull('head.deleted_at'))
            ->whereNull('head.id')->pluck('f.family_id');
        if ($headless->isEmpty()) {
            return [];
        }

        return DB::table('files')
            ->whereIn('files.family_id', $headless)->where('files.status', 'approved')->whereNull('files.deleted_at')
            ->orderByRaw(self::versionOrder())
            ->get(['files.id', 'files.family_id'])->unique('family_id')->pluck('id', 'family_id')->all();
    }

    public function scopePending($query) { return $query->where('status', 'pending'); }
    public function scopeFeatured($query) { return $query->where('is_featured', true); }
    public function scopeForGame($query, string $game) { return $query->where('game', $game); }
    public function scopePopular($query) { return $query->orderByDesc('download_count'); }
    public function scopeRecent($query) { return $query->orderByDesc('published_at'); }

    /**
     * Search scope - uses LIKE for reliable results, with FULLTEXT boost
     */
    public function scopeSearch($query, string $term)
    {
        $term = trim($term);
        if (empty($term)) return $query;

        $like = '%' . $term . '%';

        return $query->where(function ($q) use ($like, $term) {
            $q->where('title', 'LIKE', $like)
              ->orWhere('slug', $term)
              ->orWhere('description', 'LIKE', $like)
              ->orWhere('map_name', 'LIKE', $like)
              ->orWhere('original_author', 'LIKE', $like)
              ->orWhere('file_name', 'LIKE', $like)
              ->orWhere('readme_content', 'LIKE', $like);
        });
    }

    // Helpers
    public function getDisplayTitleAttribute(): string
    {
        if ($this->version) {
            return $this->title . ' - v' . $this->version;
        }
        return $this->title;
    }

    public function getFileSizeFormattedAttribute(): string
    {
        $bytes = $this->file_size;
        if ($bytes >= 1073741824) return number_format($bytes / 1073741824, 2) . ' GB';
        if ($bytes >= 1048576) return number_format($bytes / 1048576, 2) . ' MB';
        if ($bytes >= 1024) return number_format($bytes / 1024, 2) . ' KB';
        return $bytes . ' B';
    }

    public function getDownloadUrlAttribute(): string { return route('files.download', $this); }

    /**
     * Is this file a playable video that's been processed and ready to stream?
     */
    public function isPlayableVideo(): bool
    {
        return $this->playable_status === 'ready'
            && !empty($this->playable_path);
    }

    /**
     * Does this file (or its archive contents) contain a video?
     */
    public function hasVideoContent(): bool
    {
        $videoExts = ['mkv', 'mp4', 'avi', 'wmv', 'mpg', 'mpeg', 'flv', 'mov', 'webm', 'm4v'];

        if (in_array(strtolower($this->file_extension ?? ''), $videoExts, true)) {
            return true;
        }

        $fileTypes = $this->extracted_metadata['file_types'] ?? [];
        foreach ($videoExts as $ext) {
            if (!empty($fileTypes[$ext])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Streamable signed URL for the playable MP4 (inline disposition, 6h TTL).
     */
    public function getPlayableUrlAttribute(): ?string
    {
        if (!$this->isPlayableVideo()) {
            return null;
        }
        return Storage::disk('s3')->temporaryUrl(
            $this->playable_path,
            now()->addHours(6),
            [
                'ResponseContentDisposition' => 'inline',
                'ResponseContentType' => $this->playable_mime ?? 'video/mp4',
            ]
        );
    }


    /** Titelbild; sind die Bilder schon geladen (Listen), ohne eigene Abfrage je Datei. */
    private function coverScreenshot(): ?FileScreenshot
    {
        $primary = $this->relationLoaded('screenshots') && ! $this->relationLoaded('primaryScreenshot')
            ? $this->screenshots->firstWhere('is_primary', true)
            : $this->primaryScreenshot;

        return $primary ?? $this->screenshots->first();
    }

    public function getPrimaryImageUrlAttribute(): ?string
    {
        $screenshot = $this->coverScreenshot();
        if (!$screenshot) return null;
        return \Storage::disk('s3')->url($screenshot->path);
    }

    public function getThumbnailUrlAttribute(): ?string
    {
        $screenshot = $this->coverScreenshot();
        if (!$screenshot) return null;
        $path = $screenshot->thumbnail_path ?? $screenshot->path;
        return \Storage::disk('s3')->url($path);
    }

    public function isPending(): bool { return $this->status === 'pending'; }
    public function isApproved(): bool { return $this->status === 'approved'; }
    public function isRejected(): bool { return $this->status === 'rejected'; }

    // Aufrufe und Downloads sind keine Änderung an der Datei: updated_at bleibt
    public function incrementDownloads(): void { static::withoutTimestamps(fn () => $this->incrementQuietly('download_count')); }
    public function incrementViews(): void { static::withoutTimestamps(fn () => $this->incrementQuietly('view_count')); }

    public function recalculateRating(): void
    {
        $this->update([
            'average_rating' => $this->ratings()->avg('rating') ?? 0,
            'rating_count' => $this->ratings()->count(),
        ]);
    }

    /**
     * Bot/Waypoint files related to this map (this = map).
     */
    public function relatedBots()
    {
        return $this->belongsToMany(
            File::class,
            'file_map_relations',
            'map_file_id',
            'bot_file_id'
        )
            ->withPivot(['relation_type', 'confidence', 'source', 'is_manual'])
            ->withTimestamps()
            ->orderByPivot('confidence', 'desc');
    }

    /**
     * Map files this bot/waypoint file belongs to (this = bot).
     */
    public function relatedMaps()
    {
        return $this->belongsToMany(
            File::class,
            'file_map_relations',
            'bot_file_id',
            'map_file_id'
        )
            ->withPivot(['relation_type', 'confidence', 'source', 'is_manual'])
            ->withTimestamps()
            ->orderByPivot('confidence', 'desc');
    }

    public function isMap(): bool
    {
        return (int) $this->category_id === 10;
    }

    public function isBotFile(): bool
    {
        return (int) $this->category_id === 12;
    }
}