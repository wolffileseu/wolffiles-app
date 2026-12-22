<?php

namespace App\Filament\Concerns;

use Illuminate\Database\Eloquent\Model;

trait TranslatesRelationManagerTitle
{
    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return \App\Support\AdminTrans::t(static::$title ?? static::getRelationshipTitle());
    }
}
