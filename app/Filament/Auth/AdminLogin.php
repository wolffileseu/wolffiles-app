<?php

namespace App\Filament\Auth;

use App\Support\AdminUrl;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;

/**
 * Auf der Admin-Subdomain gibt es keine eigene Anmeldung: wer nicht eingeloggt
 * ist, meldet sich auf wolffiles.eu an (gleiches Formular, gleiche Sperren) und
 * landet danach wieder im Admin. Die Session gilt für *.wolffiles.eu.
 */
class AdminLogin extends Login
{
    public function mount(): void
    {
        if (AdminUrl::domain() && ! Filament::auth()->check()) {
            session()->put('url.intended', AdminUrl::to());
            $this->redirect(AdminUrl::website('login'));

            return;
        }

        parent::mount();
    }
}
