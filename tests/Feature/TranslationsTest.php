<?php

use App\Models\User;
use App\Notifications\DownloadMilestone;
use App\Notifications\Welcome;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

/** Alle Texte einer Sprache: „datei.schlüssel“ => Wert, dazu die Texte von Laravel aus der JSON-Datei. */
function translations(string $locale): array
{
    $all = [];
    foreach (glob(lang_path('en/*.php')) as $path) {
        $file = lang_path($locale.'/'.basename($path));
        $all += is_file($file) ? Arr::dot([basename($path, '.php') => require $file]) : [];
    }

    return $all;
}

/** Platzhalter eines Textes; „IP:Port“, „RtCW:n“ und Ähnliches zählen nicht. */
function placeholders(string $text): array
{
    preg_match_all('/(?<![\p{L}\d]):([a-z_]+)/u', $text, $m);

    return array_values(Arr::sort(array_unique($m[1])));
}

it('has every text in every language, with the same placeholders', function (string $locale) {
    $en = translations('en');
    $other = translations($locale);

    expect(array_keys(array_diff_key($en, $other)))->toBe([])
        ->and(array_keys(array_diff_key($other, $en)))->toBe([]);

    $wrong = [];
    foreach ($en as $key => $text) {
        $translated = $other[$key];
        if ((trim((string) $translated) === '' && trim((string) $text) !== '') || str_contains((string) $translated, '[TODO')) {
            $wrong[] = "leer: {$key}";

            continue;
        }
        foreach (placeholders($text) as $name) {
            if (! str_contains($translated, ":{$name}")) {
                $wrong[] = "fehlt: {$key} :{$name}";
            }
        }
        if ($extra = array_diff(placeholders($translated), placeholders($text))) {
            $wrong[] = "zu viel: {$key} :".implode(' :', $extra);
        }
    }
    expect($wrong)->toBe([]);
})->with(['de', 'fr', 'nl', 'pl', 'cs', 'fi', 'tr']);

it('has the texts of the framework in every language', function () {
    $keys = array_keys(json_decode(file_get_contents(lang_path('nl.json')), true));
    foreach (siteLocales() as $locale) {
        $texts = json_decode(file_get_contents(lang_path("{$locale}.json")), true);
        expect(array_diff($keys, array_keys($texts)))->toBe([], $locale);
        foreach ($keys as $key) {
            expect(placeholders($texts[$key]))->toBe(placeholders($key), "{$locale}: {$key}");
        }
    }
});

it('uses only texts that exist', function () {
    $en = translations('en');
    $files = implode('|', array_map(fn ($path) => basename($path, '.php'), glob(lang_path('en/*.php'))));
    $missing = [];
    foreach ([resource_path('views'), app_path(), base_path('routes')] as $folder) {
        foreach (Illuminate\Support\Facades\File::allFiles($folder) as $file) {
            preg_match_all("/(?:__|trans_choice|@lang)\(\s*'((?:{$files})\.[a-z0-9_.]*[a-z0-9])'\s*[,)]/", $file->getContents(), $m);
            foreach ($m[1] as $key) {
                if (! isset($en[$key]) && ! Arr::has(Arr::undot($en), $key)) {
                    $missing[] = $file->getRelativePathname().': '.$key;
                }
            }
        }
    }
    expect($missing)->toBe([]);
});

it('has a name for every state of a bug report', function () {
    foreach (['Priority', 'Severity', 'Status', 'Type'] as $enum) {
        foreach (("App\\Enums\\BugTracker\\Task{$enum}")::cases() as $case) {
            expect($case->label())->not->toContain('site.');
        }
    }
});

it('writes form errors and mails in the language of the reader', function () {
    app()->setLocale('fi');
    expect(Validator::make([], ['email' => 'required'])->errors()->first())->toBe('Kenttä ”sähköposti” on pakollinen.');

    $user = new User(['name' => 'Anna', 'locale' => 'pl']);
    expect($user->preferredLocale())->toBe('pl')
        ->and((new User(['locale' => 'xx']))->preferredLocale())->toBeNull();

    foreach (siteLocales() as $locale) {
        app()->setLocale($locale);
        $file = (new App\Models\File)->forceFill(['id' => 1, 'title' => 'Oasis', 'slug' => 'oasis']);
        foreach ([new Welcome, new DownloadMilestone($file, 100)] as $notification) {
            $mail = $notification->toMail($user);
            $html = (string) $mail->render();
            expect($mail->subject)->not->toContain('mail.')
                ->and($html)->toContain('Anna')->not->toContain('mail.welcome', 'mail.milestone', ':name', ':count');
            if ($locale !== 'en') {
                expect($html)->not->toContain('having trouble', 'All rights reserved', 'Regards');
            }
        }
    }
});

it('shows the error page for unknown addresses in the language of the browser', function () {
    $this->get('/gibt-es-nicht/wirklich/nicht', ['Accept-Language' => 'de'])->assertNotFound();
    expect(app()->getLocale())->toBe('de');
});

it('names the countries in the language of the page', function () {
    app()->setLocale('de');
    expect(App\Helpers\CountryList::display('FR', 'France'))->toBe('Frankreich')
        ->and(App\Helpers\CountryList::display(null, 'Somewhere'))->toBe('Somewhere')
        ->and(App\Helpers\CountryList::localized())->toHaveCount(count(App\Helpers\CountryList::codes()));
});

it('fills every placeholder and shows no HTML codes as text', function () {
    $en = translations('en');
    $wrong = [];
    foreach ([resource_path('views'), app_path(), base_path('routes')] as $folder) {
        foreach (Illuminate\Support\Facades\File::allFiles($folder) as $file) {
            // Texte für JavaScript (data-i18n, @json, Poll-Knopf) bekommen ihre Werte erst dort
            $code = preg_replace("/data-i18n-[^\n]*|@json\(__[^\n]*|'cooldown' =>[^\n]*/", '', $file->getContents());
            preg_match_all("/__\(\s*'([a-z_]+\.[a-z0-9_.]+)'\s*\)/", $code, $m);
            foreach ($m[1] as $key) {
                if (placeholders((string) ($en[$key] ?? ''))) {
                    $wrong[] = $file->getRelativePathname().': '.$key;
                }
            }
        }
    }
    foreach (siteLocales() as $locale) {
        foreach (translations($locale) as $key => $text) {
            // Die Vorlagen von Laravel geben pagination.* ohne Maskierung aus
            if (! str_starts_with($key, 'pagination.') && preg_match('/&(#\d+|[a-z]+);/i', (string) $text)) {
                $wrong[] = "{$locale}: {$key}";
            }
        }
    }
    expect($wrong)->toBe([]);
});

it('keeps the language of an encrypted cookie on unknown addresses', function () {
    $this->withCookie('locale', 'de')->get('/gibt-es-nicht/wirklich/nicht', ['Accept-Language' => 'en'])->assertNotFound();
    expect(app()->getLocale())->toBe('de');

    $this->withUnencryptedCookie('locale', 'kaputt')->get('/gibt-es-nicht/wirklich/nicht', ['Accept-Language' => 'fr'])->assertNotFound();
    expect(app()->getLocale())->toBe('fr');
});

it('remembers the language of the page for a new account', function () {
    Illuminate\Support\Facades\Schema::create('users', fn ($t) => [$t->id(), $t->string('email'), $t->softDeletes()]);
    config(['services.stopforumspam.enabled' => false]);
    $locale = null;
    $word = fake()->password(16, 20).'aA1!';
    User::creating(function (User $user) use (&$locale) {
        $locale = $user->locale;
        abort(418);
    });
    Illuminate\Support\Facades\Http::fake();
    $this->withoutMiddleware(App\Http\Middleware\TrackUserActivity::class)->withCookie('locale', 'de')
        ->post('/register', ['name' => 'Anna', 'email' => 'anna@example.com', 'password' => $word, 'password_confirmation' => $word])
        ->assertStatus(418);

    expect($locale)->toBe('de');
});

it('caches the embedded pages per language', function (string $method, string $model) {
    $keys = [];
    Illuminate\Support\Facades\Cache::shouldReceive('remember')->andReturnUsing(function ($key) use (&$keys) {
        $keys[] = $key;

        return 'html';
    });
    foreach (['de', 'en'] as $locale) {
        app()->setLocale($locale);
        $response = (new App\Http\Controllers\Tracker\BannerController)->$method((new $model)->forceFill(['id' => 1]), request());
        expect($response->headers->get('Cache-Control'))->toContain('private')->not->toContain('s-maxage');
    }
    expect(array_unique($keys))->toHaveCount(2);
})->with([['serverEmbed', App\Models\Tracker\TrackerServer::class], ['playerEmbed', App\Models\Tracker\TrackerPlayer::class]]);

it('uses the singular for one', function () {
    app()->setLocale('en');
    expect(trans_choice('site.contains_maps', 1, ['names' => 'oasis']))->toBe('1 BSP map: oasis')
        ->and(trans_choice('site.contains_maps', 2, ['names' => 'a, b']))->toBe('2 BSP maps: a, b')
        ->and(trans_choice('site.contains_pk3', 1))->toBe('1 PK3 file')
        ->and(trans_choice('site.thread_summary', 1, ['when' => 'now']))->toBe('1 message · last now');
});
