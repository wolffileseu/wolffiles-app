<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

class Tag extends Model
{
    use HasSlug;

    protected $fillable = ['name', 'slug'];

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()->generateSlugsFrom('name')->saveSlugsTo('slug');
    }

    /** Meistbenutzte Tags mit files_count (freigegebene Dateien); die Zahlen sind rund 10 Minuten alt, nach ruhigen Zeiten bis zu 30. */
    public static function popular(int $limit = 20): Collection
    {
        $counts = Cache::flexible("tags:popular:{$limit}", [600, 1800], fn () => DB::table('taggables')
            ->join('files', 'files.id', '=', 'taggables.taggable_id')
            ->where('taggables.taggable_type', (new File)->getMorphClass())->where('files.status', 'approved')
            ->groupBy('taggables.tag_id')->selectRaw('taggables.tag_id, COUNT(*) AS n')
            ->orderByDesc('n')->orderBy('taggables.tag_id')->limit($limit)->pluck('n', 'tag_id')->all());

        return self::whereIn('id', array_keys($counts))->get()
            ->each(fn (Tag $tag) => $tag->setAttribute('files_count', (int) $counts[$tag->id]))
            ->sortByDesc('files_count')->values();
    }

    public function files() { return $this->morphedByMany(File::class, 'taggable'); }
    public function luaScripts() { return $this->morphedByMany(LuaScript::class, 'taggable'); }
    public function posts() { return $this->morphedByMany(Post::class, 'taggable'); }
}