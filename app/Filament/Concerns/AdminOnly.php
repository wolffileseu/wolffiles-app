<?php

namespace App\Filament\Concerns;

/**
 * Bereich nur für Admins. Für Modelle ohne eigene Policy: Filament erlaubt dort sonst jedem im Admin-Bereich alles.
 */
trait AdminOnly
{
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }
}
