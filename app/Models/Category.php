<?php

namespace App\Models;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

/**
 * @property int $id
 * @property int|null $parent_id
 * @property string $name
 * @property string $slug
 * @property int $files_count
 * @property int $total_files
 * @property int $approved_files_count
 * @property bool $is_active
 */
class Category extends Model
{
    use HasFactory, HasSlug;

    protected $fillable = [
        'parent_id', 'name', 'slug', 'description', 'icon', 'image',
        'sort_order', 'is_active', 'is_visible', 'type', 'name_translations',
        'description_translations', 'files_count',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        'is_visible' => 'boolean',
            'name_translations' => 'array',
            'description_translations' => 'array',
        ];
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom('name')
            ->saveSlugsTo('slug');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id')->orderBy('sort_order');
    }

    public function files(): HasMany
    {
        return $this->hasMany(File::class);
    }

    public function luaScripts(): HasMany
    {
        return $this->hasMany(LuaScript::class);
    }

    public function approvedFiles(): HasMany
    {
        return $this->files()->where('status', 'approved');
    }

    /** approved_files_count: freigegebene Dateien, Versionen derselben Map zählen einmal (wie in der Liste der Kategorie). */
    public function scopeWithFamilyCount($query)
    {
        return $query->withAggregate(['files as approved_files_count' => fn ($q) => $q->where('status', 'approved')], DB::raw('DISTINCT '.File::FAMILY_KEY), 'count');
    }

    /** Dasselbe über mehrere Kategorien zusammen. */
    public static function familyCount(iterable $ids): int
    {
        return File::approved()->whereIn('category_id', $ids)->distinct()->count(DB::raw(File::FAMILY_KEY));
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeRoots($query)
    {
        return $query->whereNull('parent_id');
    }

    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }

    public function getTranslatedName(?string $locale = null): string
    {
        $locale = $locale ?? app()->getLocale();
        return $this->name_translations[$locale] ?? $this->name;
    }

    public function getBreadcrumb(): array
    {
        $breadcrumb = [['name' => $this->name, 'slug' => $this->slug]];
        $parent = $this->parent;

        while ($parent) {
            array_unshift($breadcrumb, ['name' => $parent->name, 'slug' => $parent->slug]);
            $parent = $parent->parent;
        }

        return $breadcrumb;
    }

    public function getTotalFilesCount(): int
    {
        $count = $this->files_count;
        foreach ($this->children as $child) {
            /** @var Category $child */
            $count += $child->getTotalFilesCount();
        }
        return $count;
    }

    protected static function booted(): void
    {
        $clearCaches = function () {
            Cache::forget('api.categories.v2');
            Cache::forget('api.uploader.tree.v1');
        };

        static::saved($clearCaches);
        static::deleted($clearCaches);
    }

}
