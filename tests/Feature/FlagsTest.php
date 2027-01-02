<?php

use App\Helpers\CountryList;
use Symfony\Component\Finder\Finder;

it('has its own flag for every country and language', function () {
    $codes = array_merge(array_keys(CountryList::codes()), array_column(config('languages'), 'country'));
    expect(count($codes))->toBeGreaterThan(150);

    foreach (array_unique(array_map('strtolower', $codes)) as $code) {
        expect(is_file(public_path("images/flags/$code.svg")))->toBeTrue("$code.svg fehlt")
            ->and(getimagesize(public_path("images/flags/$code.png"))[0] ?? 0)->toBe(48, "$code.png fehlt");
    }
});

it('loads no flags from other websites', function () {
    foreach (Finder::create()->files()->in([resource_path('views'), app_path()])->name('*.php') as $file) {
        expect(str_contains($file->getContents(), 'flagcdn.com'))->toBeFalse($file->getPathname());
    }
});

it('ships the font that draws flag characters on Windows', function () {
    foreach (['resources/css/app.css', 'resources/css/filament/admin/theme.css'] as $css) {
        expect(file_get_contents(base_path($css)))->toContain("url('/fonts/TwemojiCountryFlags.woff2')");
    }
    expect(file_get_contents(public_path('fonts/TwemojiCountryFlags.woff2'), length: 4))->toBe('wOF2');
});
