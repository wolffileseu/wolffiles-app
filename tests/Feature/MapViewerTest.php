<?php

use App\Models\File;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Str;

/** 3D-Ansicht ohne den Rest der Dateiseite, samt dem Teil am Ende des body. */
function mapViewer(string $locale, string $map = 'oasis'): string
{
    app()->setLocale($locale);
    $file = (new File)->forceFill(['id' => 7, 'map_name' => $map, 'game' => 'ET', 'bsp_path' => 'bsp/7/map.bsp']);

    return Blade::render("@include('frontend.files.partials._map_viewer') @stack('scripts')", ['file' => $file]);
}

it('shows the 3D viewer in every language and names every button', function () {
    foreach (siteLocales() as $locale) {
        $html = mapViewer($locale);
        expect($html)->not->toContain('site.')->toContain('bsp-proxy', __('site.map3d_hint_move'));

        preg_match_all('#<button([^>]*)>(.*?)</button>#s', $html, $buttons, PREG_SET_ORDER);
        expect($buttons)->not->toBeEmpty();
        foreach ($buttons as [, $attributes, $content]) {
            expect(str_contains($attributes, 'aria-label="') || trim(strip_tags($content)) !== '')->toBeTrue($attributes);
        }
    }
});

it('has every element the 3D viewer script asks for', function () {
    $html = mapViewer('en');
    preg_match_all("/(?:\\$|onPress)\('(bsp-[a-z-]*[a-z])'/", file_get_contents(public_path('js/bsp-viewer/viewer.js')), $ids);
    expect($ids[1])->not->toBeEmpty();
    foreach (array_unique($ids[1]) as $id) {
        expect($html)->toContain("id=\"{$id}\"");
    }
});

it('has every text the 3D viewer script asks for', function () {
    $config = Str::between(mapViewer('en'), 'window.bspConfig', '</script>');
    preg_match_all('/\btext\.([a-z_]+)/', file_get_contents(public_path('js/bsp-viewer/viewer.js')), $keys);
    expect($keys[1])->toContain('jump', 'crouch');
    foreach (array_unique($keys[1]) as $key) {
        expect($config)->toMatch('/[^a-z_]'.$key.'[^a-z_]/');
    }
});

it('explains walking and flying in every language', function () {
    foreach (siteLocales() as $locale) {
        expect(mapViewer($locale))->toContain('bsp-when-walking', __('site.map3d_crouch'), __('site.map3d_walk_or_fly'));
    }
});

it('does not run code from a map name', function (string $name) {
    $tags = fn (string $html) => preg_match_all('/<[a-z!\/]/i', $html);
    expect(mapViewer('en', $name))->not->toContain($name)
        ->and($tags(mapViewer('en', $name)))->toBe($tags(mapViewer('en', 'oasis')));
})->with(['</script><img src=x onerror=alert(1)>', '" autofocus onfocus="alert(1)', "' onclick='alert(1)"]);

it('loads every viewer file with a version, so browsers never keep an old one', function () {
    preg_match_all('#(?:src|href)="(/js/bsp-viewer/[^"]+)"#', mapViewer('en'), $urls);
    expect($urls[1])->toHaveCount(9)->each->toMatch('/\?v=\d+$/');
});
