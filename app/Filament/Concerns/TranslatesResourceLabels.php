<?php

namespace App\Filament\Concerns;

use App\Filament\AdminNavigation;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * Übersetzt Modell-/Navigationslabels einer Resource über lang/{de,en,fr}.json
 * und ordnet die alte Menügruppe der neuen Admin-Navigation zu.
 */
trait TranslatesResourceLabels
{
    protected static function baseModelLabel(): string
    {
        return AdminNavigation::modelLabelFor(static::class) ?? static::$modelLabel ?? static::getLabel() ?? \Filament\Support\get_model_label(static::getModel());
    }

    public static function getModelLabel(): string
    {
        return \App\Support\AdminTrans::t(static::baseModelLabel());
    }

    public static function getPluralModelLabel(): string
    {
        return \App\Support\AdminTrans::t((AdminNavigation::modelLabelFor(static::class) ? null : (static::$pluralModelLabel ?? static::getPluralLabel())) ?? Str::plural(static::baseModelLabel()));
    }

    public static function getTitleCaseModelLabel(): string
    {
        return Str::ucfirst(static::getModelLabel());
    }

    public static function getTitleCasePluralModelLabel(): string
    {
        return Str::ucfirst(static::getPluralModelLabel());
    }

    public static function getNavigationLabel(): string | Htmlable
    {
        if ($label = AdminNavigation::labelFor(static::class)) {
            return \App\Support\AdminTrans::t($label);
        }

        return static::$navigationLabel !== null
            ? \App\Support\AdminTrans::t(static::$navigationLabel)
            : static::getTitleCasePluralModelLabel();
    }

    public static function getNavigationGroup(): string | UnitEnum | null
    {
        return AdminNavigation::groupFor(static::$navigationGroup);
    }
}
