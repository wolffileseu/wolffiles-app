<?php

namespace App\Providers\Filament;

use App\Filament\AdminNavigation;
use App\Filament\Pages\Dashboard;
use App\Http\Middleware\SetAdminLocale;
use App\Support\AdminUrl;
use Filament\Actions\Action;
use Filament\Enums\ThemeMode;
use Filament\Forms\Components\Field;
use Filament\Infolists\Components\Entry;
use Filament\Tables\Columns\Column;
use Filament\Tables\Filters\BaseFilter;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Blade;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Illuminate\Support\HtmlString;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $panel = $panel
            ->default()
            ->id('admin');

        // Mit ADMIN_DOMAIN (z.B. admin.wolffiles.eu) läuft der Admin auf der Subdomain
        // im Wurzelpfad, sonst wie bisher unter /admin.
        $panel = ($domain = AdminUrl::domain())
            ? $panel->domain($domain)->path('')
            : $panel->path('admin');

        return $panel
            ->login(\App\Filament\Auth\AdminLogin::class)
            ->brandName('Wolffiles Admin')
            ->brandLogo(asset('images/wolffiles_logo.png'))
            ->brandLogoHeight('2.25rem')
            ->favicon('/favicon.svg')
            ->font('Inter')
            ->defaultThemeMode(ThemeMode::Dark)
            // Eigenes Theme (Tailwind 4, vite.admin.config.js): enthält die Utility-Klassen
            // der eigenen Admin-Seiten/Widgets. Fehlt der Build, Filament-Standard-CSS nutzen
            // statt das ganze Panel mit "Vite manifest not found" abstürzen zu lassen.
            ->when(
                is_file(public_path('build-admin/manifest.json')),
                fn (Panel $p) => $p->viteTheme('resources/css/filament/admin/theme.css', 'build-admin'),
            )
            ->colors([
                'primary' => Color::Amber,
                'danger' => Color::Rose,
                'gray' => Color::Zinc,
                'info' => Color::Sky,
                'success' => Color::Emerald,
                'warning' => Color::Orange,
            ])
            ->navigationGroups(AdminNavigation::navigationGroups())
            ->navigationItems([
                NavigationItem::make('website')
                    ->label(fn (): string => __('Back to website'))
                    ->url(fn (): string => AdminUrl::website())
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->sort(-99),
            ])
            ->userMenuItems([
                ...array_map(
                    fn (string $code, array $info) => Action::make('lang_' . $code)
                        ->label($info[0])
                        ->icon('heroicon-o-language')
                        ->url(fn (): string => request()->fullUrlWithQuery(['admin_lang' => $code]))
                        ->visible(fn (): bool => app()->getLocale() !== $code),
                    array_keys(SetAdminLocale::LOCALES),
                    SetAdminLocale::LOCALES,
                ),
            ])
            ->renderHook(
                'panels::user-menu.before',
                fn () => view('filament.partials.language-switch', [
                    'locales' => SetAdminLocale::LOCALES,
                    'current' => app()->getLocale(),
                ]),
            )
            ->renderHook(
                'panels::topbar.start',
                fn () => new HtmlString('<a href="' . e(AdminUrl::website()) . '" class="wf-website-link hidden items-center gap-1.5 px-3 text-sm text-gray-400 transition hover:text-amber-400 md:flex"><svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>wolffiles.eu</a>')
            )
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->plugins([
                FilamentShieldPlugin::make()->navigationGroup('System'),
            ])
            ->pages([
                Dashboard::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            // Sprache auch für Livewire-Requests (Tabellen, Formulare, Aktionen) setzen
            ->middleware([SetAdminLocale::class], isPersistent: true)
            ->authMiddleware([
                Authenticate::class,
            ])
            ->sidebarCollapsibleOnDesktop()
            ->maxContentWidth('full')
            ->globalSearchKeyBindings(['command+k', 'ctrl+k']);
    }

    public function boot(): void
    {
        // Alle automatisch erzeugten Beschriftungen (aus Feld-/Spaltennamen) über
        // lang/{de,en,fr}.json übersetzen.
        foreach ([Field::class, Column::class, BaseFilter::class, Entry::class, Action::class] as $component) {
            $component::configureUsing(fn ($c) => $c->translateLabel());
        }

        FilamentView::registerRenderHook(
            PanelsRenderHook::HEAD_END,
            fn (): string => Blade::render("@vite('resources/js/wikitext-editor.js')"),
        );
    }

}
