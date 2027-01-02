<?php

use App\Http\Middleware\SetLocale;
use Illuminate\Http\Request;

it('switches the language with lang and with the old locale parameter', function (string $query, string $expected) {
    $request = Request::create('/wiki/hauptseite?'.$query, 'GET', server: ['HTTP_ACCEPT_LANGUAGE' => 'de']);
    $request->setLaravelSession(app('session.store'));
    (new SetLocale)->handle($request, fn () => response('ok'));
    expect(app()->getLocale())->toBe($expected);
})->with([['lang=en', 'en'], ['locale=en', 'en'], ['lang=fr&locale=en', 'fr'], ['locale=xx', 'de'], ['locale[]=en', 'de'], ['', 'de']]);
