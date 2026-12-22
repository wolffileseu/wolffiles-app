<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\FileResource;
use App\Support\AdminUrl;
use Filament\Widgets\Widget;

/** Begrüßung mit Datum, Version und Schnellzugriffen. */
class WelcomeWidget extends Widget
{
    protected string $view = 'filament.widgets.welcome';

    protected static ?int $sort = -10;

    protected int | string | array $columnSpan = 'full';

    protected function getViewData(): array
    {
        $hour = (int) now()->format('G');
        $greeting = match (true) {
            $hour < 5 => __('Good night'),
            $hour < 12 => __('Good morning'),
            $hour < 18 => __('Good afternoon'),
            default => __('Good evening'),
        };

        $links = [
            ['label' => __('Review uploads'), 'icon' => 'heroicon-m-inbox-arrow-down', 'url' => FileResource::getUrl('index', ['tableFilters' => ['status' => ['value' => 'pending']]])],
            ['label' => __('New file'), 'icon' => 'heroicon-m-plus', 'url' => FileResource::getUrl('create')],
            ['label' => __('Open website'), 'icon' => 'heroicon-m-globe-alt', 'url' => AdminUrl::website()],
        ];

        return [
            'greeting' => $greeting,
            'name' => auth()->user()?->name,
            'date' => now()->locale(app()->getLocale())->isoFormat('dddd, D. MMMM YYYY'),
            'version' => config('app.version'),
            'links' => $links,
        ];
    }
}
