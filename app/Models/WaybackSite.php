<?php

namespace App\Models;

use App\Services\Wayback\WaybackUrl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class WaybackSite extends Model
{
    protected $fillable = [
        'domain', 'title', 'category', 'description', 'logo_page_id', 'source', 'snapshot_from', 'snapshot_to', 'include_subdomains', 'import_category_id', 'import_files',
        'status', 'is_public', 'pages_total', 'pages_done', 'pages_failed', 'bytes',
        'first_capture', 'last_capture', 'last_error', 'crawled_at',
    ];

    protected function casts(): array
    {
        return [
            'snapshot_from' => 'date',
            'snapshot_to' => 'date',
            'include_subdomains' => 'boolean',
            'import_files' => 'boolean',
            'is_public' => 'boolean',
            'crawled_at' => 'datetime',
        ];
    }

    /**
     * Seiten je Website und Status, [site_id => [status => Anzahl]], höchstens wenige Minuten alt.
     * Nur für die Reihenfolge der Hintergrundläufe: einzeln gezählt hat das jede Minute dreimal bis zu 16 s gekostet.
     */
    public static function pageCounts(): array
    {
        return Cache::flexible('wayback:page-counts', [300, 3600], function () {
            $counts = [];
            foreach (DB::table('wayback_pages')->groupBy('site_id', 'status')->selectRaw('site_id, status, COUNT(*) AS n')->get() as $row) {
                $counts[$row->site_id][$row->status] = (int) $row->n;
            }

            return $counts;
        });
    }

    /** Alle Hosts mit archivierten Seiten; über (site_id, host) nur ein Sprung je Host statt alle Seiten zu lesen. */
    public static function pageHosts(?iterable $siteIds = null): array
    {
        $ids = $siteIds === null ? null : collect($siteIds)->flip();

        return DB::table('wayback_pages')->distinct()->get(['site_id', 'host'])
            ->when($ids, fn ($rows) => $rows->filter(fn ($row) => $ids->has($row->site_id)))
            ->pluck('host')->unique()->values()->all();
    }

    /** Websites, deren Startseite noch aussteht; über url_hash gesucht, nach path müsste er alle offenen Seiten lesen. */
    public static function withPendingRoot(): array
    {
        $hashes = [];
        foreach (self::pageHosts() as $host) {
            foreach (['/', '/index.html', '/index.htm', '/index.php'] as $path) {
                $hashes[] = WaybackUrl::hash($host, $path);
            }
        }

        return collect(array_chunk($hashes, 1000))
            ->flatMap(fn ($chunk) => DB::table('wayback_pages')->whereIn('url_hash', $chunk)->where('status', 'pending')->pluck('site_id'))
            ->unique()->values()->all();
    }

    public function pages(): HasMany
    {
        return $this->hasMany(WaybackPage::class, 'site_id');
    }

    public function setDomainAttribute($value): void
    {
        $this->attributes['domain'] = \App\Services\Wayback\WaybackUrl::cleanDomain((string) $value);
    }

    public function categoryLabel(): string
    {
        return __('wayback.cat_' . ($this->category ?: 'other'));
    }

    public function url(string $path = ''): string
    {
        return \App\Services\Wayback\WaybackUrl::to($this->domain, $path);
    }

    public function years(): ?string
    {
        if (! $this->first_capture) {
            return null;
        }
        $a = substr($this->first_capture, 0, 4);
        $b = substr((string) $this->last_capture, 0, 4);

        return $a === $b || ! $b ? $a : "{$a}–{$b}";
    }

    public function logoPage(): ?WaybackPage
    {
        if ($this->logo_page_id) {
            return WaybackPage::find($this->logo_page_id);
        }
        // automatisch – stündlich neu, damit es mit dem Archivieren besser wird
        $id = \Illuminate\Support\Facades\Cache::remember("wayback:logo:{$this->id}", 3600, fn () => $this->findLogo()?->id ?? 0);

        return $id ? WaybackPage::find($id) : null;
    }

    public function logoUrl(): ?string
    {
        $p = $this->logoPage();

        return $p && $p->status === 'done' ? \App\Services\Wayback\WaybackUrl::to($p->host, $p->path) : null;
    }

    /** Bestes Logo aus den archivierten Bildern raten: "logo" im Namen, sonst Banner/Header. */
    public function findLogo(): ?WaybackPage
    {
        $hosts = [$this->domain, 'www.' . $this->domain];

        return $this->pages()
            ->where('status', 'done')
            ->where('mime', 'like', 'image/%')
            ->where('mime', 'not like', '%icon%')
            ->whereBetween('size', [1500, 600000])
            ->where(fn ($w) => $w->where('path', 'like', '%logo%')->orWhere('path', 'like', '%banner%')->orWhere('path', 'like', '%header%'))
            ->where('path', 'not like', '%sponsor%')
            ->where('path', 'not like', '%button%')
            ->orderByRaw("path like '%logo%' desc")
            ->orderByRaw('host in (?, ?) desc', $hosts)
            ->orderByRaw("path not like '%/forum%' desc")
            ->orderByDesc('timestamp')
            ->orderByRaw('length(path)')
            ->first();
    }
}
