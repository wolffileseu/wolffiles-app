<?php

use App\Actions\DeleteUserAccount;
use App\Http\Middleware\TrackUserActivity;
use App\Livewire\Settings\Privacy;
use App\Models\Donation;
use App\Models\File;
use App\Models\User;
use App\Notifications\FileRated;
use App\Notifications\Welcome;
use App\Services\Pm\PmPolicyService;
use App\Support\TopLists;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File as Files;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/** Alle Tabellen aus den Migrationen; was SQLite nicht kann (Volltext, MODIFY), entfällt. */
beforeEach(function () {
    config(['cache.default' => 'array']);
    app()->forgetInstance(RateLimiter::class);
    foreach (glob(database_path('migrations/*.php')) as $file) {
        try {
            $code = preg_replace('/^\s*\$table->fullText\(.*$/m', '', file_get_contents($file), -1, $changed);
            ($changed ? eval(preg_replace('/^<\?php/', '', $code)) : require $file)->up();
        } catch (Throwable) {
        }
    }
    Storage::fake('s3');
    Storage::fake('local');
    $this->withoutVite()->withoutMiddleware(TrackUserActivity::class);
    foreach ([1 => 'wahke', 5 => 'Anna', 6 => 'Bob'] as $id => $name) {
        DB::table('users')->insert(['id' => $id, 'name' => $name, 'email' => "{$name}@example.com", 'password' => Hash::make('Secret-word-1'), 'avatar' => "avatars/{$id}.png", 'bio' => 'Hallo', 'discord_id' => "99{$id}", 'created_at' => now(), 'updated_at' => now()]);
        Storage::disk('s3')->put("avatars/{$id}.png", 'x');
    }
    DB::table('categories')->insert(['id' => 10, 'name' => 'Maps', 'slug' => 'maps', 'is_active' => 1]);
    foreach ([1 => [5, 'approved'], 2 => [5, 'pending'], 3 => [6, 'approved'], 4 => [1, 'approved']] as $id => [$user, $status]) {
        DB::table('files')->insert(['id' => $id, 'title' => "Map {$id}", 'slug' => "map-{$id}", 'status' => $status, 'category_id' => 10, 'user_id' => $user, 'game' => 'ET', 'original_author' => 'Mapper', 'file_path' => 'x', 'file_name' => 'x.pk3',
            'file_extension' => 'pk3', 'file_size' => 1, 'file_hash' => (string) $id, 'mime_type' => 'application/zip', 'created_at' => now(), 'updated_at' => '2026-03-01 10:00:00']);
    }
    DB::table('comments')->insert(['user_id' => 5, 'commentable_type' => 'App\Models\File', 'commentable_id' => 3, 'body' => 'Schöne Map', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('favorites')->insert(['user_id' => 5, 'file_id' => 3]);
    foreach (['private' => 'Meine Maps', 'public' => 'Für alle'] as $seen => $name) {
        DB::table('file_lists')->insert(['user_id' => 5, 'name' => $name, 'visibility' => $seen, 'token' => $seen, 'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('activity_logs')->insert(['user_id' => 5, 'action' => 'register', 'properties' => json_encode(['name' => 'Anna', 'email' => 'Anna@example.com']), 'ip_address' => '192.0.2.7', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('notifications')->insert(['id' => 'a1', 'type' => 'X', 'notifiable_type' => User::class, 'notifiable_id' => 6, 'data' => json_encode(['comment_id' => 1, 'commenter_name' => 'Anna', 'body' => 'Hallo']), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('pm_conversations')->insert(['id' => 1, 'created_by' => 5, 'type' => 'direct', 'message_count' => 3, 'last_message_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    foreach ([1 => 5, 2 => 6, 3 => 5] as $id => $sender) {
        DB::table('pm_messages')->insert(['id' => $id, 'conversation_id' => 1, 'sender_id' => $sender, 'body' => "Text {$id}", 'created_at' => now(), 'updated_at' => now()]);
    }
    foreach ([5, 6] as $id) {
        DB::table('pm_conversation_participants')->insert(['conversation_id' => 1, 'user_id' => $id, 'joined_at' => now()]);
    }
    DB::table('pm_message_reports')->insert(['message_id' => 3, 'conversation_id' => 1, 'reporter_id' => 6, 'reason_code' => 'other', 'created_at' => now(), 'updated_at' => now()]);
});

/** Was nach dem Löschen von Anna gelten muss, egal auf welcher Seite. */
function expectAnnaGone(): void
{
    expect(DB::table('files')->orderBy('id')->pluck('user_id')->all())->toBe([5, 5, 6, 1])
        ->and(json_encode(DB::table('users')->where('id', 5)->first()))->not->toContain('Anna')->not->toContain('Hallo')->not->toContain('995')
        ->and(DB::table('users')->where('id', 5)->first())->deleted_at->not->toBeNull()->deleted_by->toBe('self')
        ->and(DB::table('comments')->value('user_id'))->toBe(5)
        ->and(json_encode(DB::table('activity_logs')->where('action', 'register')->first()))->not->toContain('Anna')->not->toContain('192.0.2.7')
        ->and(DB::table('notifications')->value('data'))->toBe('{"comment_id":1,"commenter_name":"User Deleted","body":"Hallo"}')
        ->and(DB::table('favorites')->count())->toBe(0)
        ->and(DB::table('file_lists')->pluck('name')->all())->toBe(['Für alle'])
        ->and(DB::table('pm_messages')->pluck('id')->all())->toBe([1, 2, 3])
        ->and(Storage::disk('s3')->exists('avatars/5.png'))->toBeFalse()->and(Storage::disk('s3')->exists('avatars/6.png'))->toBeTrue()
        ->and(User::withTrashed()->find(5)->display_name)->toBe('User Deleted')
        ->and(User::find(6)->display_name)->toBe('Bob');
}

it('keeps everything public and removes the person on the privacy page', function () {
    $this->actingAs(User::find(5));
    Livewire::test(Privacy::class)->set('deleteConfirm', 'nein')->call('deleteAccount')->assertHasErrors('deleteConfirm');
    expect(DB::table('users')->where('id', 5)->value('name'))->toBe('Anna');
    Livewire::test(Privacy::class)->set('deleteConfirm', 'LOESCHEN')->call('deleteAccount')->assertHasNoErrors();
    expectAnnaGone();
    $this->assertGuest();
});

it('does the same in the normal settings', function () {
    $this->actingAs(User::find(5))->delete('/my/settings', ['password' => 'falsch'])->assertSessionHasErrors('password');
    expect(DB::table('users')->where('id', 5)->value('name'))->toBe('Anna');
    $this->actingAs(User::find(5))->delete('/my/settings', ['password' => 'Secret-word-1'])->assertRedirect('/');
    expectAnnaGone();
});

it('shows the right name on the pages', function (Closure $remove, string $label) {
    DB::table('files')->where('id', 3)->update(['user_id' => 5]);
    DB::table('forum_categories')->insert(['id' => 1, 'name' => 'Allgemein', 'slug' => 'allgemein', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('forum_threads')->insert(['id' => 1, 'forum_category_id' => 1, 'user_id' => 5, 'title' => 'Hilfe zur Map', 'slug' => 'hilfe', 'last_post_user_id' => 5, 'last_post_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('forum_posts')->insert(['forum_thread_id' => 1, 'user_id' => 5, 'body' => 'Mein Beitrag', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('donations')->insert(['user_id' => 5, 'donor_name' => 'Anna B.', 'amount' => 5, 'currency' => 'EUR', 'source' => 'paypal', 'status' => 'completed', 'created_at' => now(), 'updated_at' => now()]);
    User::find(6)->notifyNow(new FileRated(File::find(1), User::find(5), 4), ['database']);
    $this->actingAs(User::find(6))->get('/search?author=Anna')->assertSee('Map 3');
    $remove(User::find(5));
    app('auth')->forgetGuards();

    $this->get('/user/5')->assertNotFound();
    foreach (['/files/map-3' => 'Schöne Map', '/forum/allgemein' => 'Hilfe zur Map', '/forum/allgemein/hilfe' => 'Mein Beitrag'] as $url => $text) {
        $this->get($url)->assertOk()->assertSee($text)->assertSee($label)->assertDontSee('Anna')->assertDontSee('/user/5"', false)->assertDontSee('avatars/5.png');
    }
    $this->actingAs(User::find(6))->get(route('dm.show', 1))->assertOk()->assertSee('Text 1')->assertSee($label)->assertDontSee('Anna');
    $this->get(route('dm.inbox'))->assertOk()->assertSee($label)->assertDontSee('Anna');
    $this->get('/dm/compose?to=5')->assertOk()->assertDontSee('Anna');
    $this->get('/dm/settings')->assertOk()->assertDontSee('Anna');
    $this->get('/notifications')->assertOk()->assertSee($label)->assertDontSee('Anna');
    $this->get('/search?author=Anna')->assertOk()->assertDontSee('Map 3');
    expect(Donation::first()->display_name)->toBe($label);
    $this->getJson('/api/v1/files/map-3')->assertOk()->assertSee($label)->assertDontSee('Anna');
    expect(TopLists::uploaders()->pluck('name')->all())->not->toContain('Anna')
        ->and(app(PmPolicyService::class)->canSendTo(User::find(6), User::withTrashed()->find(5)))->toMatchArray(['ok' => false, 'reason' => 'recipient_gone']);
})->with([
    'selbst gelöscht' => [fn (User $u) => app(DeleteUserAccount::class)->execute($u), 'User Deleted'],
    'vom Admin gelöscht' => [fn (User $u) => $u->delete(), 'User Blocked'],
    'gesperrt' => [fn (User $u) => $u->forceFill(['is_active' => false])->saveQuietly(), 'User Blocked'],
]);

it('remembers an admin deletion, forgets it on restore and sends nothing to deleted accounts', function () {
    Notification::fake();
    $anna = User::find(5);
    $anna->delete();
    expect(DB::table('users')->where('id', 5)->first())->deleted_by->toBe('admin')->name->toBe('Anna');
    $anna->notify(new Welcome);
    Notification::assertNothingSent();
    $anna->restore();
    expect(User::find(5))->deleted_by->toBeNull()->display_name->toBe('Anna');
    $anna->notify(new Welcome);
    Notification::assertCount(1);
});

it('throws blocked people out at once, in the browser and in the api', function () {
    $anna = User::find(5);
    $token = $anna->createToken('app')->plainTextToken;
    $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();
    app('auth')->forgetGuards();
    $this->actingAs($anna)->get('/my/settings')->assertOk();
    DB::table('users')->where('id', 5)->update(['is_active' => false]);
    $this->actingAs(User::find(5))->get('/my/settings')->assertRedirect('/login');
    $this->assertGuest('web');
    app('auth')->forgetGuards();
    $this->flushSession()->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
});

it('uses the public name on every public page', function () {
    $hits = [];
    foreach (['frontend', 'forum', 'bug', 'components'] as $dir) {
        foreach (Files::allFiles(resource_path("views/{$dir}")) as $file) {
            if (! str_starts_with($file->getFilename(), 'admin-claim') && preg_match('/(?<!auth\(\))->(user|sender|lastPostUser|editor|reporter|assignee|createdBy|applicant|blocked)\??->name\b|user\.name|user:id,name|sender:id,name/', $file->getContents())) {
                $hits[] = $file->getRelativePathname();
            }
        }
    }
    expect($hits)->toBe([]);
});
