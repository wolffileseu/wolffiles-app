<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WaybackSite extends Model
{
    protected $fillable = [
        'domain', 'title', 'description', 'source', 'snapshot_from', 'snapshot_to', 'include_subdomains', 'import_category_id', 'import_files',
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
}
