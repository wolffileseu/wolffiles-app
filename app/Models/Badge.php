<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

class Badge extends Model
{
    use HasSlug;

    protected $fillable = [
        'name', 'slug', 'description', 'icon', 'color',
        'criteria_type', 'criteria_value', 'is_active', 'sort_order',
        'group', 'tier', 'is_secret',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_secret' => 'boolean', 'tier' => 'integer', 'criteria_value' => 'integer'];
    }

    public function getSlugOptions(): SlugOptions
    {
        // Am Slug hängen die Übersetzungen: Umbenennen ändert ihn nicht
        return SlugOptions::create()->generateSlugsFrom('name')->saveSlugsTo('slug')->doNotGenerateSlugsOnUpdate();
    }

    public function users()
    {
        return $this->belongsToMany(User::class, 'user_badges')->withPivot('earned_at')->withTimestamps();
    }

    /** Name in der Sprache des Lesers; eigene Abzeichen ohne Übersetzung zeigen den Namen aus der Datenbank. */
    public function label(?string $locale = null): string
    {
        return $this->translated('name', $locale) ?? (string) $this->name;
    }

    public function hint(?string $locale = null): string
    {
        return $this->translated('desc', $locale) ?? (string) $this->description;
    }

    /** Geheime Abzeichen erkennt nur, wer sie selbst hat, auch auf fremden Profilen. Eine Abfrage je Seite, und nur wenn ein geheimes vorkommt. */
    public function hiddenFor(?User $viewer): bool
    {
        return $this->getAttribute('is_secret') && ! $viewer?->badges->contains('id', $this->id);
    }

    private function translated(string $part, ?string $locale): ?string
    {
        $key = "badges.{$part}.{$this->slug}";
        $text = __($key, [], $locale);

        return $this->slug && is_string($text) && $text !== $key ? $text : null;
    }
}
