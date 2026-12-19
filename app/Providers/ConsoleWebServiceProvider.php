<?php

declare(strict_types=1);

namespace App\Providers;

use App\Console\Web\ConsoleRegistry;
use App\Console\Web\Contracts\ArchiveGateway;
use App\Console\Web\Gateways\EloquentArchiveGateway;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class ConsoleWebServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Swap this line to point the file commands at a different source.
        $this->app->bind(ArchiveGateway::class, EloquentArchiveGateway::class);

        $this->app->singleton(ConsoleRegistry::class, fn ($app) => new ConsoleRegistry($app));
    }

    public function boot(): void
    {
        RateLimiter::for('console', function (Request $request): Limit {
            return Limit::perMinute((int) config('console.rate_limit', 40))
                ->by($request->user()?->id ?: $request->ip());
        });
    }
}
