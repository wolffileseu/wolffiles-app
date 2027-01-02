<?php

use App\Models\Setting;
use App\Support\SettingStore;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    Schema::create('settings', fn ($t) => [$t->id(), $t->string('group')->default('general'), $t->string('key')->unique(),
        $t->text('value')->nullable(), $t->string('type')->default('string'), $t->text('description')->nullable(), $t->timestamps()]);
});

function countQueries(Closure $fn): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $fn();

    return count(DB::getQueryLog());
}

/** Wie eine neue Anfrage: nur der gemeinsame Cache bleibt. */
function nextRequest(): void
{
    app()->forgetScopedInstances();
}

it('keeps types and defaults', function () {
    Setting::set('a', '1', 'boolean');
    Setting::set('b', '', 'boolean');
    Setting::set('c', '12', 'integer');
    Setting::set('d', ['x' => ['ü']], 'json');
    Setting::set('e', 'text');
    Setting::set('f', null);

    foreach ([fn () => null, nextRequest(...)] as $between) {
        $between();
        expect(Setting::get('a'))->toBeTrue()->and(Setting::get('b', true))->toBeFalse()->and(Setting::get('c'))->toBe(12)
            ->and(Setting::get('d'))->toBe(['x' => ['ü']])->and(Setting::get('e'))->toBe('text')
            ->and(Setting::get('f', 'x'))->toBeNull()->and(Setting::get('fehlt', 'x'))->toBe('x');
    }
});

it('asks the database once, then the cache', function () {
    Setting::set('a', '1');
    nextRequest();
    $this->travel(6)->seconds();
    expect(countQueries(fn () => array_map(fn ($i) => Setting::get($i % 2 ? 'a' : "fehlt{$i}"), range(1, 33))))->toBe(1);
    nextRequest();
    expect(countQueries(fn () => Setting::get('a')))->toBe(0);
});

it('shows every change at once, whichever way it is written', function () {
    $seen = function () {
        nextRequest();

        return Setting::get('a');
    };
    Setting::set('a', 'eins');
    expect($seen())->toBe('eins');
    Setting::set('a', 'zwei');
    expect(Setting::get('a'))->toBe('zwei')->and($seen())->toBe('zwei');
    Setting::where('key', 'a')->first()->update(['value' => 'drei']);
    expect($seen())->toBe('drei');
    Setting::where('key', 'a')->first()->delete();
    expect($seen())->toBeNull();
});

it('does not put uncommitted values into the shared cache', function () {
    Setting::set('a', 'alt');
    Setting::get('a');
    try {
        DB::transaction(function () {
            Setting::set('a', 'neu');
            expect(Setting::get('a'))->toBe('neu');
            throw new RuntimeException('zurück');
        });
    } catch (RuntimeException) {
    }
    nextRequest();
    expect(Setting::get('a'))->toBe('alt');

    DB::transaction(fn () => Setting::set('a', 'neu'));
    nextRequest();
    expect(Setting::get('a'))->toBe('neu');
});

it('does not let a slow reader put the old value back', function () {
    Setting::set('a', 'alt');
    nextRequest();
    $this->travel(1)->minutes();
    $once = true;
    DB::listen(function ($query) use (&$once) {
        if ($once && str_starts_with($query->sql, 'select')) {
            $once = false;
            (new Setting)->newQuery()->toBase()->where('key', 'a')->update(['value' => 'neu']); // andere Anfrage speichert genau jetzt
            (new SettingStore)->flush();
        }
    });
    Setting::get('a');
    nextRequest();
    expect(Setting::get('a'))->toBe('neu');
});

it('reads long lists on their own', function () {
    $long = range(1, 5000);
    Setting::set('lang', $long, 'json');
    nextRequest();
    $this->travel(6)->seconds();
    expect(Setting::get('lang'))->toBe($long)
        ->and(strlen(serialize(Cache::get(SettingStore::CACHE_KEY))))->toBeBetween(15, 500);
});

it('works without the cache server', function () {
    Setting::set('a', 'da');
    nextRequest();
    Cache::shouldReceive('get', 'put', 'add')->andThrow(new RuntimeException('Redis weg'));
    expect(Setting::get('a'))->toBe('da');
    Setting::set('a', 'neu');
    expect(Setting::get('a'))->toBe('neu');
});
