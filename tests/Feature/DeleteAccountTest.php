<?php

use App\Actions\DeleteUserAccount;
use App\Http\Middleware\TrackUserActivity;
use App\Livewire\Settings\Privacy;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/** Alle Tabellen aus den Migrationen; was SQLite nicht kann (Volltext, MODIFY), entfällt. */
beforeEach(function () {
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
    DB::table('file_lists')->insert(['user_id' => 5, 'name' => 'Meine Maps', 'token' => 'abc', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('pm_conversations')->insert(['id' => 1, 'created_by' => 5, 'type' => 'direct', 'message_count' => 3, 'created_at' => now(), 'updated_at' => now()]);
    foreach ([1 => 5, 2 => 6, 3 => 5] as $id => $sender) {
        DB::table('pm_messages')->insert(['id' => $id, 'conversation_id' => 1, 'sender_id' => $sender, 'body' => "Text {$id}", 'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('pm_message_reports')->insert(['message_id' => 3, 'conversation_id' => 1, 'reporter_id' => 6, 'reason_code' => 'other', 'created_at' => now(), 'updated_at' => now()]);
});

/** Was nach dem Löschen von Anna gelten muss, egal auf welcher Seite. */
function expectAnnaGone(): void
{
    expect(DB::table('files')->orderBy('id')->pluck('user_id')->all())->toBe([1, 1, 6, 1])
        ->and(DB::table('files')->where('id', 1)->first())->original_author->toBe('Mapper')->updated_at->toBe('2026-03-01 10:00:00')
        ->and(DB::table('users')->where('id', 1)->first())->total_uploads->toBe(2)->name->toBe('wahke')
        ->and(json_encode(DB::table('users')->where('id', 5)->first()))->not->toContain('Anna')->not->toContain('Hallo')->not->toContain('995')
        ->and(DB::table('users')->where('id', 5)->value('deleted_at'))->not->toBeNull()
        ->and(DB::table('comments')->value('user_id'))->toBe(5)
        ->and(DB::table('favorites')->count())->toBe(0)->and(DB::table('file_lists')->count())->toBe(0)
        ->and(DB::table('pm_messages')->pluck('id')->all())->toBe([2, 3]) // 3 ist gemeldet
        ->and(Storage::disk('s3')->exists('avatars/5.png'))->toBeFalse()->and(Storage::disk('s3')->exists('avatars/6.png'))->toBeTrue()
        ->and(DB::table('users')->where('id', 6)->value('name'))->toBe('Bob');
}

it('hands the uploads over and removes the person on the privacy page', function () {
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

it('leaves the files alone when the main account itself goes', function () {
    app(DeleteUserAccount::class)->execute(User::find(1));
    expect(DB::table('files')->where('id', 4)->value('user_id'))->toBe(1)->and(User::find(1))->toBeNull();
});
