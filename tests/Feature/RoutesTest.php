<?php

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;

it('answers 404 instead of an error when an address has text or a huge number instead of an id', function () {
    $open = collect(Router::getRoutes()->getRoutes())
        ->filter(fn (Route $route) => preg_match('/^(App\\\\|Closure)/', $route->getActionName()))
        ->flatMap(function (Route $route) {
            return collect($route->signatureParameters())
                ->filter(fn ($p) => $p->getType() instanceof ReflectionNamedType && $p->getType()->getName() === 'int')
                ->filter(fn ($p) => in_array($p->getName(), $route->parameterNames(), true))
                ->filter(function ($p) use ($route) {
                    $pattern = $route->wheres[$p->getName()] ?? '.+';

                    return preg_match("/^(?:{$pattern})$/", 'abc') || preg_match("/^(?:{$pattern})$/", '99999999999999999999') || ! preg_match("/^(?:{$pattern})$/", '12');
                })
                ->map(fn ($p) => $route->uri().' {'.$p->getName().'}');
        });

    expect($open->values()->all())->toBe([]);
});

it('finds no page for text instead of an id', function (string $address) {
    $this->withoutVite()->withoutMiddleware(App\Http\Middleware\TrackUserActivity::class)->get($address)->assertNotFound();
})->with([
    '/wiki/a/diff/x/1', '/wiki/a/diff/1/x', '/bsp-proxy/abc', '/bsp-proxy/99999999999999999999', '/tex-proxy/abc/t.jpg', '/bsp-shaders/abc',
    '/api/v1/tracker/players/abc/stats', '/api/v1/tracker/servers/99999999999999999999',
]);

it('asks the storage for shaders only when the 3D view opens and never remembers a failure', function () {
    expect(file_get_contents(resource_path('views/frontend/files/show.blade.php')))->not->toContain("disk('s3')->files(");
    Illuminate\Support\Facades\Storage::shouldReceive('disk')->with('s3')->andThrow(new RuntimeException('weg'));
    $this->getJson('/bsp-shaders/5')->assertOk()->assertExactJson([]);
    Illuminate\Support\Facades\Storage::swap($ok = Mockery::mock());
    $ok->shouldReceive('disk')->andReturn($ok)->shouldReceive('files')->andReturn(['bsp/5/assets/scripts/a.shader', 'bsp/5/assets/scripts/b.txt']);
    $this->getJson('/bsp-shaders/5')->assertOk()->assertExactJson(['/tex-proxy/5/scripts/a.shader']);
});
