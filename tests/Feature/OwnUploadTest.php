<?php

use App\Http\Controllers\Frontend\ClanFastDlController;
use App\Http\Controllers\Frontend\DemoController;
use App\Http\Controllers\Frontend\FileController;
use App\Models\User;
use App\Services\MultipartUploadService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/*
 * Die Formulare bekommen den Speichernamen eines großen Uploads vom Browser zurück. Ohne Prüfung ließe sich
 * damit jede fremde Datei eintragen, beim Clan-FastDL sogar löschen.
 */
beforeEach(function () {
    Storage::fake('s3');
    Schema::create('users', fn ($t) => [$t->id(), $t->string('name')->nullable(), $t->timestamps(), $t->softDeletes()]);
    Schema::create('fastdl_clans', fn ($t) => [$t->id(), $t->string('slug'), $t->integer('leader_user_id'), $t->boolean('is_active'), $t->integer('storage_limit_mb'), $t->integer('storage_used_mb')->default(0), $t->timestamps()]);
    Schema::create('fastdl_clan_admins', fn ($t) => [$t->integer('clan_id'), $t->integer('user_id'), $t->timestamps()]);
    Schema::create('fastdl_clan_files', fn ($t) => [$t->id(), $t->integer('clan_id'), $t->string('directory'), $t->string('filename'), $t->string('s3_path'), $t->integer('file_size'), $t->boolean('is_active'), $t->timestamps()]);
    DB::table('fastdl_clans')->insert(['id' => 1, 'slug' => 'wir', 'leader_user_id' => 7, 'is_active' => 1, 'storage_limit_mb' => 10]);
    $user = new User(['name' => 'Anna']);
    $user->id = 7;
    $this->actingAs($user);
});

/** Die Fehler des Formulars, leer wenn es den Upload annimmt. */
function formErrors(string $controller, string $method, array $input): array
{
    try {
        app($controller)->$method(Request::create('/x', 'POST', $input));
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

it('accepts only uploads of the same user and target', function (string $controller, string $method, string $target) {
    $errors = fn (string $key) => formErrors($controller, $method, ['file_s3_key' => $key, 'file_filename' => 'a.pk3', 'file_size' => 5]);
    MultipartUploadService::remember('files/fremd.pk3', 8, $target);
    MultipartUploadService::remember('files/anderes-ziel.pk3', 7, 'x');
    MultipartUploadService::remember('files/eigen.pk3', 7, $target);

    expect($errors('files/2020/01/irgendeine.pk3'))->toHaveKey('file_s3_key')
        ->and($errors('files/fremd.pk3'))->toHaveKey('file_s3_key')
        ->and($errors('files/anderes-ziel.pk3'))->toHaveKey('file_s3_key')
        ->and($errors('files/eigen.pk3'))->not->toHaveKey('file_s3_key')->not->toBeEmpty(); // es fehlen noch Titel, Ordner …
})->with([
    'files' => [FileController::class, 'store', 'files'],
    'demos' => [DemoController::class, 'store', 'demos'],
    'fastdl' => [ClanFastDlController::class, 'upload', 'fastdl'],
]);

it('keeps clan uploads inside the folder of the clan', function () {
    Storage::disk('s3')->put('fastdl/uploads/u.pk3', 'neu');
    Storage::disk('s3')->put('files/wichtig.pk3', 'alt');
    MultipartUploadService::remember('fastdl/uploads/u.pk3', 7, 'fastdl');
    $errors = fn (string $directory, string $name) => formErrors(ClanFastDlController::class, 'upload',
        ['file_s3_key' => 'fastdl/uploads/u.pk3', 'file_filename' => $name, 'file_size' => 3, 'directory' => $directory]);

    foreach (['..', '../..', '../anderer', 'etmain/../..', '.', '/files', "etmain\n"] as $bad) {
        expect($errors($bad, 'a.pk3'))->toHaveKey('directory');
    }
    foreach (['../../../../files/wichtig.pk3', '..', 'a\\b.pk3', 'x/y.pk3'] as $bad) {
        expect($errors('etmain', $bad))->toHaveKey('file_filename');
    }
    expect(Storage::disk('s3')->get('files/wichtig.pk3'))->toBe('alt');

    expect($errors('etmain', 'Meine Map (v1.2) [b].pk3'))->toBe([])
        ->and(Storage::disk('s3')->get('fastdl/clans/wir/etmain/Meine Map (v1.2) [b].pk3'))->toBe('neu')
        ->and(DB::table('fastdl_clan_files')->count())->toBe(1);
});
