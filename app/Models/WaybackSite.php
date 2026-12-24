<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
