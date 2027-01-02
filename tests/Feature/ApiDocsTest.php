<?php

use App\Support\ApiDocs;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

const API_LANGUAGES = ['en', 'de', 'fr', 'nl', 'pl', 'tr', 'cs', 'fi'];

/** Alle Routen unter /api als "GET /api/v1/…" => Route */
function apiRoutes(): array
{
    $out = [];
    foreach (Route::getRoutes() as $route) {
        if (str_starts_with($route->uri(), 'api/')) {
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $out[$method.' /'.$route->uri()] = $route;
            }
        }
    }

    return $out;
}

function docsRoute(array $endpoint): ?RoutingRoute
{
    return collect(Route::getRoutes()->getRoutes())->first(fn ($r) => '/'.$r->uri() === $endpoint['path'] && in_array($endpoint['method'], $r->methods()));
}

it('describes every api route and nothing that does not exist', function () {
    $described = array_map(fn ($e) => $e['method'].' '.$e['path'], ApiDocs::endpoints());
    $routes = array_filter(array_keys(apiRoutes()), fn ($name) => ! Str::is(ApiDocs::internal(), ltrim(explode(' ', $name, 2)[1], '/')));

    expect(array_values(array_diff($routes, $described)))->toBe([]) // neue Route: in resources/docs/api.php beschreiben
        ->and(array_keys(array_filter(ApiDocs::endpoints(), fn ($e) => ! docsRoute($e))))->toBe([])
        ->and(count($described))->toBe(count(array_unique($described)));
});

it('has no outdated entry among the internal routes', function () {
    $uris = array_map(fn ($r) => $r->uri(), apiRoutes());
    foreach (ApiDocs::internal() as $pattern) {
        expect(array_filter($uris, fn ($u) => Str::is($pattern, $u)))->not->toBe([], $pattern);
    }
});

it('names the real limits, path parameters, cache and login of every route', function () {
    foreach (ApiDocs::endpoints() as $id => $e) {
        $route = docsRoute($e);
        $middleware = $route->gatherMiddleware();
        $excluded = $route->excludedMiddleware();
        $limits = array_map(fn ($m) => (int) explode(',', Str::after($m, 'throttle:'))[0],
            array_filter($middleware, fn ($m) => is_string($m) && str_starts_with($m, 'throttle:') && ! in_array($m, $excluded)));
        if (str_starts_with($e['path'], '/api/')) {
            expect($limits ? min($limits) : null)->toBe($e['limit'], $id)
                ->and(in_array('api.cache', $middleware) ? $e['cache'] : 0)->toBe($e['cache'], $id);
        }
        expect(in_array('auth:sanctum', $middleware))->toBe($e['auth'] === 'token', $id)
            ->and(in_array(App\Http\Middleware\ValidateClanApiKey::class, $middleware))->toBe($e['auth'] === 'clan', $id)
            ->and(array_keys(array_filter($e['params'], fn ($p) => $p['in'] === 'path')))->toBe($route->parameterNames(), $id)
            ->and(array_diff(array_keys($e['try']), array_keys($e['params'])))->toBe([], $id);
    }
});

it('separates the counters of the limits', function () {
    foreach (apiRoutes() as $name => $route) {
        foreach ($route->gatherMiddleware() as $m) {
            if (is_string($m) && preg_match('/^throttle:\d/', $m)) {
                expect(substr_count($m, ','))->toBe(2, $name); // drittes Wort fehlt: teilt sich den Zähler mit der Anmeldung
            }
        }
    }
});

it('serves a valid OpenAPI 3.1 file', function () {
    app()->forgetInstance(Illuminate\Cache\RateLimiter::class); // beim Start schon mit dem Speicher "database" gebaut
    $api = $this->getJson('/api/v1/openapi.json')->assertOk()->json();

    $operations = collect($api['paths'])->flatMap(fn ($methods) => array_values($methods));
    expect($api['openapi'])->toBe('3.1.0')
        ->and($operations)->toHaveCount(count(ApiDocs::endpoints()))
        ->and($operations->pluck('operationId')->unique())->toHaveCount($operations->count())
        ->and($operations->pluck('tags')->flatten()->unique()->diff(array_column($api['tags'], 'name'))->all())->toBe([]);

    $types = ['string', 'integer', 'number', 'boolean', 'object', 'array', 'null'];
    $walk = function (array $node, string $at) use (&$walk, $api, $types) {
        foreach ($node as $key => $value) {
            if ($key === '$ref') {
                expect(Arr::has($api, str_replace('/', '.', substr($value, 2))))->toBeTrue("$at: $value");
            }
            if ($key === 'type' && ! is_array($value) && str_contains($at, 'schema')) {
                expect(in_array($value, $types) || str_contains($at, 'securitySchemes'))->toBeTrue("$at: $value");
            }
            if (in_array($key, ['description', 'summary'], true) && is_string($value)) {
                expect($value)->not->toStartWith('api.', $at); // Text fehlt
            }
            if (is_array($value)) {
                $walk($value, "$at/$key");
            }
        }
    };
    $walk($api, '');

    foreach ($api['paths'] as $path => $methods) {
        preg_match_all('/{(\w+)}/', $path, $names);
        foreach ($methods as $operation) {
            expect(array_column(array_filter($operation['parameters'] ?? [], fn ($p) => $p['in'] === 'path'), 'name'))->toBe($names[1], $path)
                ->and($operation['responses'])->not->toBeEmpty();
        }
    }
});

it('has every text in all languages', function () {
    $english = Arr::dot(require lang_path('en/api.php'));
    $needed = array_map(fn ($s) => 's.'.$s, array_keys(ApiDocs::sections()));
    $walk = function (mixed $spec) use (&$walk, &$needed) {
        if (is_array($spec)) {
            array_map($walk, $spec);
        } elseif (is_string($spec) && str_contains($spec, '|')) {
            $needed[] = 'f.'.explode('|', $spec)[1];
        }
    };
    $walk((require resource_path('docs/api.php'))['schemas']);
    foreach (ApiDocs::endpoints() as $id => $e) {
        array_push($needed, "e.$id.t", "e.$id.d", ...array_map(fn ($p) => Str::after($p['text'], 'api.'), array_values($e['params'])), ...array_map(fn ($s) => 'err.'.$s, ApiDocs::errors($e)));
        $walk($e['returns']);
    }
    expect(array_values(array_diff(array_unique($needed), array_keys($english))))->toBe([])
        ->and(array_values(array_diff(preg_grep('/^(e|p|f|s|err)\./', array_keys($english)), $needed)))->toBe([]); // übrig gebliebene Texte

    foreach (API_LANGUAGES as $language) {
        $texts = Arr::dot(require lang_path($language.'/api.php'));
        expect(array_keys($texts))->toBe(array_keys($english), $language);
        foreach ($texts as $key => $text) {
            // Code bleibt in jeder Sprache derselbe, sonst stimmt die Erklärung nicht
            preg_match_all('/`[^`]+`|:n\b/', $text, $code);
            preg_match_all('/`[^`]+`|:n\b/', $english[$key], $wanted);
            expect(trim($text))->not->toBe('', "$language $key")
                ->and(array_values(array_diff(array_unique($wanted[0]), $code[0])))->toBe([], "$language $key");
        }
    }
});

it('shows the page in every language', function () {
    // Ohne Kopf und Menü der Website, die brauchen halb die Datenbank
    $views = sys_get_temp_dir().'/api-docs-test/components/layouts';
    Illuminate\Support\Facades\File::ensureDirectoryExists($views);
    file_put_contents($views.'/app.blade.php', '<main>{{ $slot }}</main>');
    view()->getFinder()->prependLocation(dirname($views, 2));

    foreach (API_LANGUAGES as $language) {
        app()->setLocale($language);
        $html = view('frontend.api-docs')->render();
        expect($html)->toContain(e(__('api.e.files_search.t')), 'data-path="/api/v1/tracker/rankings"', 'href="/api/v1/files/search?q=goldrush&amp;limit=3"')
            ->and(substr_count($html, ' data-endpoint '))->toBe(count(ApiDocs::endpoints()))
            ->and($html)->not->toMatch('/>\s*(api|messages)\.[a-z_.]+\s*</');
    }
});
