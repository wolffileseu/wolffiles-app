<?php

namespace App\Models\Concerns;

use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

/**
 * Die Adresse entsteht beim Anlegen und bleibt: Sonst baut jedes Speichern (auch eine Bewertung) sie neu, und die alte
 * führt ins Leere. Von Hand lässt sie sich weiter ändern; leer gespeichert entsteht sie neu.
 */
trait HasFixedSlug
{
    use HasSlug;

    protected function fixedSlug(string $from): SlugOptions
    {
        $options = SlugOptions::create()->generateSlugsFrom($from)->saveSlugsTo('slug');

        return $this->exists && filled($this->slug) ? $options->doNotGenerateSlugsOnUpdate() : $options;
    }
}
