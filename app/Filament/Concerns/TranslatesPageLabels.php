<?php

namespace App\Filament\Concerns;

use App\Filament\AdminNavigation;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

/** Übersetzt Titel/Navigationslabel einer Admin-Seite und ordnet die Menügruppe zu. */
trait TranslatesPageLabels
{
    public function getTitle(): string | Htmlable
    {
        $title = parent::getTitle();

        return is_string($title) ? \App\Support\AdminTrans::t($title) : $title;
    }

    public static function getNavigationLabel(): string | Htmlable
    {
        $label = AdminNavigation::labelFor(static::class) ?? parent::getNavigationLabel();

        return is_string($label) ? \App\Support\AdminTrans::t($label) : $label;
    }

    public static function getNavigationGroup(): string | UnitEnum | null
    {
        return AdminNavigation::groupFor(parent::getNavigationGroup());
    }
}
