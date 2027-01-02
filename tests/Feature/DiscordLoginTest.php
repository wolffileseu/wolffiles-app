<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->withoutVite();
    $this->withoutMiddleware(\App\Http\Middleware\TrackUserActivity::class); // zählt Besucher in eigenen Tabellen
    Schema::create('users', fn ($t) => [$t->id(), $t->string('name')->nullable(), $t->string('email')->nullable(), $t->string('password')->nullable(),
        $t->string('discord_id')->nullable()->unique(), $t->string('discord_username')->nullable(), $t->timestamp('email_verified_at')->nullable(), $t->boolean('is_active')->default(true),
        $t->string('locale')->default('en'), $t->string('remember_token')->nullable(), $t->timestamp('last_login_at')->nullable(), $t->timestamps(), $t->softDeletes()]);
    DB::table('users')->insert([
        ['id' => 1, 'name' => 'Chef', 'email' => 'chef@example.org', 'discord_id' => null, 'email_verified_at' => now()],
        ['id' => 2, 'name' => 'Zwei', 'email' => 'zwei@example.org', 'discord_id' => '222', 'email_verified_at' => now()],
        ['id' => 3, 'name' => 'Offen', 'email' => 'offen@example.org', 'discord_id' => null, 'email_verified_at' => null],
    ]);
});

function discordReturns(array $user): void
{
    Http::fake(['*/oauth2/token' => Http::response(['access_token' => 'x']), '*/users/@me' => Http::response($user + ['username' => 'jemand'])]);
}

it('never logs in with an e-mail address that Discord has not confirmed', function (array $extra) {
    discordReturns(['id' => '999', 'email' => 'chef@example.org'] + $extra);

    $this->withSession(['discord_state' => 's'])->get('/auth/discord/callback?code=c&state=s')->assertRedirect(route('login'));

    expect(Auth::check())->toBeFalse()->and(DB::table('users')->where('id', 1)->value('discord_id'))->toBeNull()->and(DB::table('users')->count())->toBe(3);
})->with([[['verified' => false]], [[]], [['verified' => 'true']]]);

it('does not replace the Discord of an account', function (string $email) {
    discordReturns(['id' => '999', 'email' => $email, 'verified' => true]);

    $this->withSession(['discord_state' => 's'])->get('/auth/discord/callback?code=c&state=s')->assertRedirect(route('login'));

    expect(Auth::check())->toBeFalse()->and(DB::table('users')->where('discord_id', '999')->exists())->toBeFalse();
})->with(['zwei@example.org']);

it('refuses an answer that does not belong to this visitor', function (array $session, string $query) {
    discordReturns(['id' => '999', 'email' => 'x@example.org', 'verified' => true]);

    $this->actingAs(User::find(1))->withSession($session)->get('/auth/discord/callback?code=c'.$query)->assertRedirect(route('login'));

    expect(DB::table('users')->where('id', 1)->value('discord_id'))->toBeNull();
    Http::assertNothingSent();
})->with([[[], ''], [[], '&state=s'], [['discord_state' => 's'], ''], [['discord_state' => 's'], '&state=t'], [['discord_state' => 's'], '&state[]=s']]);

it('connects Discord to the logged in account, but not one that is in use', function () {
    discordReturns(['id' => '222', 'email' => 'x@example.org', 'verified' => true]);
    $this->actingAs(User::find(1))->withSession(['discord_state' => 's'])->get('/auth/discord/callback?code=c&state=s')->assertRedirect(route('profile.settings'))->assertSessionHas('error');
    expect(DB::table('users')->where('id', 1)->value('discord_id'))->toBeNull();
});

it('connects with the state from its own redirect', function () {
    discordReturns(['id' => '999', 'email' => null]);
    $this->actingAs(User::find(1));
    parse_str(parse_url($this->get('/auth/discord')->headers->get('Location'), PHP_URL_QUERY), $query);

    $this->get('/auth/discord/callback?code=c&state='.$query['state'])->assertRedirect(route('profile.settings'))->assertSessionHas('success');
    expect(DB::table('users')->where('id', 1)->value('discord_id'))->toBe('999');
});
