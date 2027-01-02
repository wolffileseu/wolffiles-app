<?php

use App\Models\Clan;
use App\Models\ClanApplication;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

it('saves an application to a clan', function () {
    Schema::create('clan_applications', function ($t) {
        $t->id();
        foreach (['clan_id', 'applicant_user_id'] as $c) {
            $t->integer($c);
        }
        foreach (['player_name', 'contact', 'message', 'status'] as $c) {
            $t->string($c)->nullable();
        }
        $t->timestamps();
    });
    Illuminate\Support\Facades\Route::bind('managedClan', fn () => (new Clan)->forceFill(['id' => 55]));
    $user = (new User)->forceFill(['id' => 7, 'locale' => 'de']);

    $this->withoutMiddleware(App\Http\Middleware\TrackUserActivity::class)->actingAs($user)
        ->post('/clan/test/apply', ['player_name' => 'Anna', 'message' => 'Ich will mitspielen'])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(ClanApplication::first()->only(['clan_id', 'applicant_user_id', 'player_name']))
        ->toEqual(['clan_id' => 55, 'applicant_user_id' => 7, 'player_name' => 'Anna']);
});
