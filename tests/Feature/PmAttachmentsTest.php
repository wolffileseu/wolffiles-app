<?php

use App\Exceptions\Pm\RateLimitExceededException;
use App\Filament\Resources\PmConversationResource\Pages\ViewPmConversation;
use App\Filament\Resources\PmMessageReportResource\Pages\EditPmMessageReport;
use App\Http\Middleware\TrackUserActivity;
use App\Models\Pm\PmAdminAccessLog;
use App\Models\Pm\PmAttachment;
use App\Models\Pm\PmConversation;
use App\Models\Pm\PmEvidenceSnapshot;
use App\Models\Pm\PmMessage;
use App\Models\User;
use App\Services\Pm\PmAttachmentScanner;
use App\Services\Pm\PmAttachmentService;
use App\Services\Pm\PmRateLimiter;
use App\Support\PmFileType;
use App\Support\StaffDmMessage;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Tabelle mit freien Textspalten, Zeitstempeln und deleted_at. */
function pmTable(string $name, array $columns): void
{
    Schema::create($name, function (Blueprint $t) use ($columns) {
        $t->id();
        foreach ($columns as $c) {
            $t->text($c)->nullable();
        }
        $t->timestamps();
        $t->softDeletes();
    });
}

function pmUser(string $name, ?string $role = null): User
{
    $user = (new User)->forceFill(['name' => $name, 'email' => strtolower($name).'@example.com', 'locale' => 'de', 'is_active' => true]);
    $user->save();
    $role && $user->assignRole($role);

    return $user;
}

function pmPdf(string $name = 'Omni-Bot Wiki.pdf', string $more = ''): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n".$more);
}

/** Echte Bilddatei, 1×1 oder größer. */
function pmPng(string $name = 'bild.png', int $width = 20): UploadedFile
{
    return UploadedFile::fake()->image($name, $width, 10);
}

/** Eigener Ordner je Testprozess, nach jedem Test wieder weg. */
function pmTemp(): string
{
    $dir = sys_get_temp_dir().'/pm-clam-'.getmypid();
    is_dir($dir) || mkdir($dir);

    return $dir;
}

/** clamscan-Ersatz vor dem echten im PATH: „normal“ meldet Dateien mit VIRUS-TEST, „kaputt“ bricht ab, „stumm“ meldet einen Fund ohne Datei. */
function pmScanner(string $mode): void
{
    $dir = pmTemp();
    $script = match ($mode) {
        'normal' => 'for d; do :; done; c=0; for f in "$d"/*; do if grep -q VIRUS-TEST "$f"; then echo "$f: Test.Virus-1 FOUND"; c=1; fi; done; exit $c',
        'kaputt' => 'echo "LibClamAV Error: No supported database files found"; exit 2',
        'stumm' => 'exit 1',
        'hängt' => 'sleep 30',
        // wie clamscan: ohne --alert-exceeds-max heißt Ausgelassenes nur „OK“
        'zu viel' => 'for d; do :; done; case "$*" in *--alert-exceeds-max=yes*) ;; *) exit 0;; esac; c=0; for f in "$d"/*; do if grep -q ZU-VIEL "$f"; then echo "$f: Heuristics.Limits.Exceeded.MaxFiles FOUND"; c=1; fi; done; exit $c',
        // bricht ab, sobald eine bestimmte Datei dabei ist; den Fund davor meldet er noch
        'eine kaputt' => 'for d; do :; done; c=0; for f in "$d"/*; do if grep -q VIRUS-TEST "$f"; then echo "$f: Test.Virus-1 FOUND"; c=1; fi; if grep -q KAPUTT "$f"; then exit 2; fi; done; exit $c',
    };
    file_put_contents("{$dir}/clamscan", "#!/bin/sh\n{$script}\n");
    chmod("{$dir}/clamscan", 0755);
    putenv('PATH='.$dir.':'.str_replace($dir.':', '', getenv('PATH')));
}

function pmScan(): void
{
    Artisan::call('pm:scan-attachments', ['--new' => true]);
}

afterEach(function () {
    putenv('PATH='.str_replace(pmTemp().':', '', getenv('PATH')));
    File::deleteDirectory(pmTemp());
});

beforeEach(function () {
    (require database_path('migrations/2026_02_10_122517_create_permission_tables.php'))->up();
    pmTable('users', ['name', 'email', 'discord_id', 'locale', 'notification_preferences', 'is_active', 'deleted_by', 'last_activity_at', 'avatar', 'remember_token']);
    foreach (glob(database_path('migrations/2026_05_10_13*.php')) as $file) {
        (require $file)->up();
    }
    (require database_path('migrations/2027_01_02_150000_add_scan_and_owner_to_pm_message_attachments.php'))->up();
    pmTable('badges', ['slug']);
    pmTable('notifications', ['notifiable_type', 'notifiable_id', 'read_at']);
    pmTable('menus', ['location']);
    pmTable('wallpapers', ['is_active', 'sort_order']);
    pmTable('site_stats', ['key', 'value']);
    pmTable('partner_links', ['is_active', 'sort_order']);
    pmTable('settings', ['key', 'type', 'value']);
    pmTable('seasonal_events', ['is_active', 'starts_at', 'ends_at']);
    pmTable('fastdl_clans', ['leader_user_id', 'is_active']);
    pmTable('fastdl_clan_admins', ['clan_id', 'user_id']);

    config(['app.admin_domain' => null, 'services.telegram.enabled' => false, 'services.clamav.enabled' => true, 'support.discord.bot_token' => null]);
    $this->withoutVite()->withoutMiddleware(TrackUserActivity::class)->withCookie('locale', 'de');
    Queue::fake();
    Storage::fake('pm');
    Storage::fake('s3');
    pmScanner('normal');
    $this->limiter = Mockery::mock(PmRateLimiter::class)->shouldIgnoreMissing();
    app()->instance(PmRateLimiter::class, $this->limiter);

    $super = Role::create(['name' => 'super_admin', 'guard_name' => 'web']);
    foreach (['view_any_pm::conversation', 'view_pm::conversation', 'create_pm::evidence::snapshot', 'view_any_pm::message::report', 'view_pm::message::report', 'update_pm::message::report'] as $permission) {
        $super->givePermissionTo(Permission::create(['name' => $permission, 'guard_name' => 'web']));
    }
    Role::create(['name' => 'admin', 'guard_name' => 'web']);
    $this->anna = pmUser('Anna');
    $this->bob = pmUser('Bob');
    $this->carl = pmUser('Carl');
});

/** Anna schreibt Bob; liefert die Anhänge. */
function pmSend($test, array $files, string $body = 'Hallo'): Collection
{
    $test->actingAs($test->anna)->post('/dm', ['recipient_id' => $test->bob->id, 'body' => $body, 'files' => $files])->assertSessionHasNoErrors()->assertRedirect('/dm/1');

    return PmMessage::latest('id')->first()->attachments;
}

it('takes files with a new conversation and with a reply, with and without JavaScript', function () {
    [$pdf] = pmSend($this, [pmPdf()]);
    $this->actingAs($this->bob)->postJson('/dm/1/reply', ['body' => 'Danke', 'files' => [pmPng(), pmPdf('zwei.pdf')]])
        ->assertOk()->assertExactJson(['redirect' => url('/dm/1')]);

    $files = PmAttachment::all();
    expect($files->pluck('original_filename')->all())->toBe(['Omni-Bot Wiki.pdf', 'bild.png', 'zwei.pdf'])
        ->and($files->pluck('user_id')->all())->toBe([$this->anna->id, $this->bob->id, $this->bob->id])
        ->and($pdf->sha256)->toBe(hash('sha256', "%PDF-1.4\n"))
        ->and($pdf->mime_type)->toBe('application/pdf')
        ->and($files[1]->width)->toBe(20)
        ->and($files->pluck('scan_status')->unique()->all())->toBe(['waiting']);
    $this->get('/dm/1')->assertOk()->assertSee(__('messages.dm_sent'));
});

it('sends a message that consists of files only', function () {
    pmSend($this, [pmPdf()], '');
    expect(PmMessage::first()->body)->toBe('');
    $this->actingAs($this->bob)->get('/dm')->assertOk()->assertSee('Dateien: 1');
    $this->get('/dm/1')->assertOk()->assertSee('Omni-Bot Wiki.pdf');

    // Ganz ohne Inhalt geht nicht
    $this->post('/dm/1/reply', ['body' => ' '])->assertSessionHasErrors('body');
    expect(PmMessage::count())->toBe(1);
});

it('names every file that is refused and keeps nothing', function () {
    $response = $this->actingAs($this->anna)->postJson('/dm', ['recipient_id' => $this->bob->id, 'body' => 'x', 'files' => [
        pmPdf('gut.pdf'),
        UploadedFile::fake()->createWithContent('böse.php', '<?php echo 1;'),
        UploadedFile::fake()->createWithContent('leer.txt', ''),
        pmPdf('gross.pdf')->size(61 * 1024),
        UploadedFile::fake()->createWithContent('falsch.pdf', 'kein PDF'),
    ]])->assertUnprocessable();

    expect($response->json('errors.files'))->toHaveCount(4)
        ->and(implode(' ', $response->json('errors.files')))->toContain('böse.php', 'leer.txt', 'gross.pdf', 'falsch.pdf', '60 MB')->not->toContain('gut.pdf')
        ->and(PmConversation::count())->toBe(0)
        ->and(Storage::disk('pm')->allFiles())->toBe([]);

    // Ohne JavaScript: zurück zum Formular, der Text bleibt
    $this->from('/dm/compose')->post('/dm', ['recipient_id' => $this->bob->id, 'body' => 'Mein Text', 'files' => [pmPdf('x.exe')]])
        ->assertRedirect('/dm/compose')->assertSessionHasErrors('files')->assertSessionHasInput('body', 'Mein Text');
});

it('limits number, size of a message and storage of a user', function () {
    $send = fn (array $files) => $this->actingAs($this->anna)->postJson('/dm', ['recipient_id' => $this->bob->id, 'files' => $files]);

    expect($send(array_map(fn ($i) => pmPdf("{$i}.pdf"), range(1, 11)))->json('errors.files.0'))->toContain('10')
        ->and($send([pmPdf('a.pdf')->size(50 * 1024), pmPdf('b.pdf')->size(50 * 1024), pmPdf('c.pdf')->size(50 * 1024)])->json('errors.files.0'))->toContain('95 MB');

    $send(array_map(fn ($i) => pmPdf("{$i}.pdf"), range(1, 10)))->assertOk();
    DB::table('pm_message_attachments')->where('id', 1)->update(['file_size_bytes' => 1024 ** 3 - 50]);
    expect($send([pmPdf('mehr.pdf', str_repeat('x', 100))])->assertUnprocessable()->json('errors.files.0'))->toContain('1 GB')
        ->and(PmMessage::count())->toBe(1);

    // Gelöschtes zählt nicht mehr, Bobs Platz ist sein eigener
    DB::table('pm_message_attachments')->where('id', 1)->update(['purged_at' => now()]);
    $send([pmPdf('mehr.pdf', str_repeat('x', 100))])->assertOk();
    expect(app(PmAttachmentService::class)->usedBytes($this->bob))->toBe(0);

    // Der Webserver muss die Grenzen annehmen
    $ini = parse_ini_file(public_path('.user.ini'));
    expect((int) $ini['upload_max_filesize'])->toBeGreaterThan(config('pm.max_attachment_size_mb'))
        ->and((int) $ini['post_max_size'])->toBeGreaterThan(config('pm.max_attachments_total_mb'));
});

it('counts messages with files in the rate limit and leaves no files behind', function () {
    $this->limiter->shouldReceive('hit')->with(Mockery::any(), 'send_message')->andThrow(new RateLimitExceededException('send_message', 'hour', 30, 600));
    $this->actingAs($this->anna)->postJson('/dm', ['recipient_id' => $this->bob->id, 'files' => [pmPdf()]])
        ->assertUnprocessable()->assertJsonValidationErrors(['body' => '10 Minuten']);
    expect(Storage::disk('pm')->allFiles())->toBe([])->and(PmMessage::count())->toBe(0);
});

it('removes the files again when the message cannot be saved', function () {
    PmAttachment::creating(fn () => throw new RuntimeException('Datenbank weg'));
    $this->actingAs($this->anna)->postJson('/dm', ['recipient_id' => $this->bob->id, 'body' => 'x', 'files' => [pmPdf()]])->assertServerError();
    PmAttachment::flushEventListeners();

    expect(Storage::disk('pm')->allFiles())->toBe([])->and(PmMessage::count())->toBe(0);

    // Auch die Nachfrage beim Aufräumen scheitert: gemeldet wird trotzdem der erste Fehler
    PmAttachment::creating(function () {
        Schema::drop('pm_message_attachments');
        throw new RuntimeException('Datenbank weg');
    });
    $checked = app(PmAttachmentService::class)->check($this->anna, [pmPdf()]);
    expect(fn () => app(PmAttachmentService::class)->store($this->anna, $checked, fn () => PmMessage::create(['conversation_id' => 1, 'sender_id' => $this->anna->id, 'body' => 'x'])))
        ->toThrow(RuntimeException::class, 'Datenbank weg');
    PmAttachment::flushEventListeners();
});

it('keeps the message when the queue is down', function () {
    Queue::shouldReceive('connection')->andThrow(new RuntimeException('Redis weg'));
    $this->actingAs($this->anna)->postJson('/dm', ['recipient_id' => $this->bob->id, 'body' => 'x', 'files' => [pmPdf()]])->assertOk();
    expect(PmAttachment::first()->scan_status)->toBe('waiting');
});

it('checks the content against the ending', function (string $name, string $content, bool $ok) {
    $path = tempnam(pmTemp(), 'pmt');
    file_put_contents($path, $content);
    $extension = PmFileType::extension($name);
    expect($extension !== null && PmFileType::mime($path, $extension) !== null)->toBe($ok);
    unlink($path);
})->with([
    'pk3' => ['a.pk3', "PK\x03\x04xxxx", true],
    'zip is no exe' => ['a.zip', "MZ\x90\0", false],
    '7z' => ['a.7z', "7z\xBC\xAF\x27\x1C\0", true],
    'rar' => ['a.rar', "Rar!\x1A\x07\x01\0", true],
    'cfg with latin1 and colours' => ['server.cfg', "set sv_hostname \"^1Gr\xFC\xDFe\"\n", true],
    'log' => ['etconsole.log', "]\\quit\n", true],
    'upper case' => ['README.TXT', 'Hallo', true],
    'utf-16 text' => ['a.txt', "\xFF\xFEH\0i\0", true],
    'utf-16 html' => ['a.txt', "\xFF\xFE".mb_convert_encoding('<html>', 'UTF-16LE', 'UTF-8'), false],
    'program as text' => ['a.txt', "MZ\x90\0\x03", false],
    'html as text' => ['a.txt', "\xEF\xBB\xBF \n<!DOCTYPE html><script>", false],
    'html behind a comment' => ['a.log', '<!-- x --><svg onload=alert(1)>', false],
    'php as cfg' => ['a.cfg', '<?php system(1);', false],
    'pdf as text' => ['a.txt', '%PDF-1.4', false],
    'lua' => ['a.lua', "-- x\nfunction et_InitGame() end", true],
    'bot script' => ['oasis.gm', 'global OnMapLoad = function() {};', true],
    'bsp' => ['oasis.bsp', "IBSP\x2F\0\0\0", true],
    'wrong bsp' => ['oasis.bsp', 'VBSP', false],
    'demo' => ['x.dm_84', "\x4A\x07\0\0\xBD\x22\0\0\x55\x45\x8E\xAB", true],
    'text as demo' => ['x.dm_84', 'Das ist ein Text und keine Demo', false],
    'waypoints' => ['oasis.way', "\x09\x01\0\0\0".str_pad('Sun May 31', 32).str_repeat("\0", 42), true],
    'text as waypoints' => ['oasis.way', str_repeat('<html>', 20), false],
    'tga' => ['a.tga', "\0\0\x02\0\0\0\0\0\0\0\0\0\x20\0\x20\0\x18\x20xxx", true],
    'wrong tga' => ['a.tga', str_repeat('A', 50), false],
    'wav' => ['a.wav', "RIFF\0\0\0\0WAVEfmt ", true],
    'webp is no wav' => ['a.wav', "RIFF\0\0\0\0WEBP", false],
    'ogg' => ['a.ogg', "OggS\0", true],
    'pdf with html in front' => ['a.pdf', '<html><!-- %PDF-1.4 -->', false],
    'png that is a svg' => ['a.png', '<svg xmlns="http://www.w3.org/2000/svg"/>', false],
    'zip as docx' => ['a.docx', "PK\x03\x04xxxx", false],
    'installer as doc' => ['a.doc', "PK\x03\x04", false],
    'svg' => ['a.svg', '<svg/>', false],
    'html' => ['a.html', 'x', false],
    'double ending' => ['a.pdf.exe', '%PDF-1.4', false],
    'script' => ['a.js', 'x', false],
    'no ending' => ['php', 'x', false],
]);

it('knows office documents and refuses macros', function () {
    $make = function (array $entries) {
        $path = tempnam(pmTemp(), 'pmz');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return $path;
    };
    $word = ['[Content_Types].xml' => 'x', 'word/document.xml' => 'x'];
    expect(PmFileType::mime($make($word), 'docx'))->toContain('wordprocessingml')
        ->and(PmFileType::mime($make($word), 'xlsx'))->toBeNull()
        ->and(PmFileType::mime($make($word + ['word/vbaProject.bin' => 'x']), 'docx'))->toBeNull()
        ->and(PmFileType::mime($make(['mimetype' => 'application/vnd.oasis.opendocument.text']), 'odt'))->toContain('opendocument.text')
        ->and(PmFileType::mime($make(['mimetype' => 'application/vnd.oasis.opendocument.text']), 'ods'))->toBeNull();
});

it('never allows dangerous endings, whatever the config says later', function () {
    expect(array_intersect(PmFileType::allowed(), ['html', 'htm', 'xhtml', 'svg', 'xml', 'php', 'phtml', 'phar', 'js', 'mjs', 'exe', 'dll', 'msi', 'bat', 'cmd', 'ps1', 'sh', 'jar', 'docm', 'xlsm', 'hta', 'lnk', 'scr']))->toBe([]);
    // Jede erlaubte Endung hat eine eigene Prüfung: beliebige Bytes fallen überall durch
    $path = tempnam(pmTemp(), 'pmt');
    file_put_contents($path, "\xFF\0\x07 Unsinn \0\0".str_repeat("\xEE", 100));
    foreach (PmFileType::allowed() as $extension) {
        expect(PmFileType::mime($path, $extension))->toBeNull($extension);
    }
});

it('cleans the name that is shown', function () {
    expect(PmAttachmentService::cleanName("..\\..\\a/b\u{202E}fdp.pdf"))->toBe('a bfdp.pdf')
        ->and(PmAttachmentService::cleanName("x\r\nSet-Cookie: a.txt"))->toBe('xSet-Cookie a.txt')
        ->and(PmAttachmentService::cleanName('.txt'))->toBe('file.txt')
        ->and(PmAttachmentService::cleanName("\xFF\xFE.pdf"))->toBe('file.pdf')
        ->and(PmAttachmentService::cleanName('pdf'))->toBe('pdf')
        ->and(PmAttachmentService::cleanName('...'))->toBe('file')
        ->and(PmAttachmentService::cleanName('Übersicht »Öl«.pdf'))->toBe('Übersicht »Öl«.pdf')
        ->and(mb_strlen($long = PmAttachmentService::cleanName(str_repeat('ä', 300).'.pdf')))->toBeLessThanOrEqual(180)
        ->and($long)->toEndWith('.pdf');
});

it('stores privately under a random name, never in the public bucket', function () {
    [$file] = pmSend($this, [pmPdf('geheim.pdf')]);

    expect($file->storage_path)->toMatch('#^\d{4}/\d{2}/[A-Za-z0-9]{40}$#')
        ->and($file->storage_disk)->toBe('pm')
        ->and(Storage::disk('s3')->allFiles())->toBe([])
        ->and($file->toArray())->not->toHaveKeys(['storage_path', 'storage_disk']);

    // Echte Einstellung, nicht die Test-Platte
    $disk = (require config_path('filesystems.php'))['disks']['pm'];
    expect($disk['driver'])->toBe('local')->and($disk['serve'])->toBeFalse()->and($disk)->not->toHaveKey('url')
        ->and($disk['root'])->not->toStartWith(public_path())->not->toStartWith(storage_path('app/public'))->not->toStartWith(storage_path('app/private'))
        ->and(file_get_contents(config_path('pm.php')))->not->toContain('PM_ATTACHMENT_DISK');
});

it('gives the recipient a file only after a clean scan', function () {
    [$file] = pmSend($this, [pmPdf()]);
    $url = "/dm/files/{$file->id}";

    $this->actingAs($this->bob)->get($url)->assertForbidden();
    $this->get('/dm/1')->assertSee('Virenprüfung läuft')->assertDontSee($url);
    $this->actingAs($this->anna)->get($url)->assertOk(); // die eigene

    pmScan();
    $response = $this->actingAs($this->bob)->get($url)->assertOk()->assertDownload('Omni-Bot Wiki.pdf');
    expect($response->headers->get('Content-Disposition'))->toStartWith('attachment')
        ->and($response->headers->get('Content-Type'))->toBe('application/octet-stream')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Content-Security-Policy'))->toContain("default-src 'none'", 'sandbox')
        ->and($response->headers->get('X-Robots-Tag'))->toContain('noindex')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store', 'private')->not->toContain('public')
        ->and($response->streamedContent())->toBe("%PDF-1.4\n");
    $this->get('/dm/1')->assertSee('kein Virus gefunden')->assertSee($url);
});

it('blocks an infected file for everyone and says why', function () {
    $files = pmSend($this, [pmPdf('krank.pdf', 'VIRUS-TEST'), pmPdf('gesund.pdf')]);
    pmScan();

    expect($files->map->fresh()->map->state()->all())->toBe(['infected', 'clean'])
        ->and($files[0]->fresh()->scan_result)->toBe('Test.Virus-1');
    foreach ([$this->anna, $this->bob] as $user) {
        $this->actingAs($user)->get('/dm/files/1')->assertForbidden();
        $this->get('/dm/files/2')->assertOk();
        $this->get('/dm/1')->assertSee('wurde ein Virus gefunden')->assertDontSee('/dm/files/1"', false);
    }
    $this->actingAs(pmUser('Root', 'super_admin'))->get('/admin-tools/pm-attachments/1')->assertForbidden();
});

it('never takes a broken scanner for a clean result and tries again', function (string $mode) {
    pmScanner($mode);
    pmSend($this, [pmPdf(), pmPdf('b.pdf')]);
    pmScan();

    expect(PmAttachment::orderBy('id')->pluck('scan_status')->all())->toBe(['unchecked', 'unchecked'])
        ->and(PmAttachment::first()->scan_result)->toStartWith('Scan error');
    $this->actingAs($this->bob)->get('/dm/files/1')->assertForbidden();
    $this->get('/dm/1')->assertSee('Nicht geprüft')->assertDontSee('kein Virus gefunden');

    // Nicht sofort wieder, aber nach einer Stunde
    pmScanner('normal');
    Artisan::call('pm:scan-attachments');
    expect(PmAttachment::first()->scan_status)->toBe('unchecked');
    $this->travel(61)->minutes();
    Artisan::call('pm:scan-attachments');
    expect(PmAttachment::orderBy('id')->pluck('scan_status')->all())->toBe(['clean', 'clean']);
})->with(['kaputt', 'stumm']);

it('does not call a file clean that was only partly scanned', function () {
    pmScanner('zu viel');
    pmSend($this, [pmPdf('viel.pdf', 'ZU-VIEL'), pmPdf('gut.pdf')]);
    pmScan();
    expect(PmAttachment::orderBy('id')->pluck('scan_status')->all())->toBe(['unchecked', 'clean'])
        ->and(PmAttachment::first()->scan_result)->toContain('Limits.Exceeded');
    $this->actingAs($this->bob)->get('/dm/files/1')->assertForbidden();
});

it('stops a hanging scanner and leaves nothing behind', function () {
    pmScanner('hängt');
    pmSend($this, [pmPdf(), pmPdf('b.pdf')]);
    $start = microtime(true);
    app(PmAttachmentScanner::class)->scan(PmAttachment::all()->toBase(), 4);

    expect(microtime(true) - $start)->toBeLessThan(15)
        ->and(PmAttachment::orderBy('id')->pluck('scan_status')->all())->toBe(['unchecked', 'unchecked'])
        ->and(PmAttachment::first()->scan_result)->toStartWith('Scan error: timeout')
        ->and(glob(storage_path('app/temp/pm-scan-*')))->toBe([]);
});

it('does not let one broken file lock the others or hide a find', function () {
    pmScanner('eine kaputt');
    pmSend($this, [pmPdf('krank.pdf', 'VIRUS-TEST'), pmPdf('gut.pdf'), pmPdf('kaputt.pdf', 'KAPUTT')]);
    pmScan();
    expect(PmAttachment::orderBy('id')->pluck('scan_status')->all())->toBe(['infected', 'clean', 'unchecked']);
});

it('shows a visible state when neither schedule nor scanner work', function () {
    pmSend($this, [pmPdf()]);
    $this->travel(16)->minutes();
    $this->actingAs($this->bob)->get('/dm/1')->assertSee('Nicht geprüft')->assertDontSee('Virenprüfung läuft');
    Artisan::call('pm:scan-attachments');
    expect(PmAttachment::first()->state())->toBe('clean');

    config(['services.clamav.enabled' => false]);
    $this->actingAs($this->anna)->post('/dm/1/reply', ['files' => [pmPdf('b.pdf')]]);
    pmScan();
    expect(PmAttachment::find(2)->state())->toBe('unchecked');
    expect(PmAttachment::find(2)->scan_result)->toBe('Scanner disabled')->and(PmAttachment::find(1)->state())->toBe('clean');
});

it('does not call a missing file clean', function () {
    [$file] = pmSend($this, [pmPdf()]);
    Storage::disk('pm')->delete($file->storage_path);
    pmScan();
    expect($file->fresh()->scan_status)->toBe('unchecked')
        ->and(glob(storage_path('app/temp/pm-scan-*')))->toBe([]);
    $this->actingAs($this->anna)->get('/dm/files/1')->assertNotFound();
});

it('uses the reading rules for downloads', function () {
    pmSend($this, [pmPdf(), pmPng()]);
    pmScan();
    $member = fn (User $u) => DB::table('pm_conversation_participants')->where('user_id', $u->id);

    auth()->logout();
    $this->get('/dm/files/1')->assertRedirect('/login');
    $this->actingAs($this->carl)->get('/dm/files/1')->assertNotFound();
    $this->get('/dm/files/2/preview')->assertNotFound();
    $this->get('/dm/files/999')->assertNotFound();
    $this->get('/admin-tools/pm-attachments/1')->assertForbidden();

    // Ausgeblendet oder blockiert: gelesen werden darf weiter
    $member($this->bob)->update(['deleted_at' => now()]);
    DB::table('pm_user_blocks')->insert(['blocker_id' => $this->bob->id, 'blocked_id' => $this->anna->id]);
    $this->actingAs($this->bob)->get('/dm/1')->assertOk();
    $this->get('/dm/files/1')->assertOk();
    $this->actingAs($this->anna)->get('/dm/files/1')->assertOk();
    $this->postJson('/dm/1/reply', ['files' => [pmPdf()]])->assertUnprocessable();

    // Verlassen: weder Nachricht noch Datei, auch die eigene nicht
    $member($this->anna)->update(['left_at' => now()]);
    $this->get('/dm/1')->assertForbidden();
    $this->get('/dm/files/1')->assertNotFound();
});

it('shows only real raster images as a preview', function () {
    pmSend($this, [pmPng(), pmPdf(), pmPng('riesig.png')]);
    $this->actingAs($this->bob)->get('/dm/files/1/preview')->assertNotFound(); // noch nicht geprüft
    pmScan();
    DB::table('pm_message_attachments')->where('id', 3)->update(['width' => 20000, 'height' => 20000]);

    $image = $this->get('/dm/files/1/preview')->assertOk();
    expect($image->headers->get('Content-Type'))->toBe('image/png')
        ->and($image->headers->get('Content-Disposition'))->toStartWith('inline')
        ->and($image->headers->get('Content-Security-Policy'))->toContain('sandbox')
        ->and($image->headers->get('Cache-Control'))->toContain('private')->not->toContain('public');
    $this->get('/dm/files/2/preview')->assertNotFound();
    $this->get('/dm/files/3/preview')->assertNotFound();
    $this->get('/dm/1')->assertSee('/dm/files/1/preview')->assertDontSee('/dm/files/2/preview')->assertDontSee('/dm/files/3/preview');
});

it('does not read large files into memory', function () {
    $path = tempnam(pmTemp(), 'pmg');
    file_put_contents($path, "%PDF-1.4\n");
    $f = fopen($path, 'r+');
    ftruncate($f, 50 * 1024 ** 2);
    fclose($f);

    memory_reset_peak_usage();
    $before = memory_get_usage();
    pmSend($this, [new UploadedFile($path, 'gross.pdf', null, null, true)]);
    DB::table('pm_message_attachments')->update(['scan_status' => 'clean']);
    $response = $this->actingAs($this->bob)->get('/dm/files/1')->assertOk();
    $bytes = 0;
    ob_start(function ($chunk) use (&$bytes) {
        $bytes += strlen($chunk);

        return '';
    }, 65536);
    $response->baseResponse->sendContent();
    ob_end_clean();

    expect($bytes)->toBe(50 * 1024 ** 2)->and(memory_get_peak_usage() - $before)->toBeLessThan(25 * 1024 ** 2);
});

it('deletes files with the text when the time is up, also of messages without text', function () {
    [$old] = pmSend($this, [pmPdf()], '');
    $this->travel(config('pm.retention_body_days') - 1)->days();
    Artisan::call('pm:purge-retention');
    Storage::disk('pm')->assertExists($old->storage_path);

    $this->travel(2)->days();
    [$new] = pmSend($this, [pmPdf('neu.pdf')]);
    Artisan::call('pm:purge-retention', ['--dry-run' => true]);
    Storage::disk('pm')->assertExists($old->storage_path);
    Artisan::call('pm:purge-retention');

    Storage::disk('pm')->assertMissing($old->storage_path)->assertExists($new->storage_path);
    $old->refresh();
    expect($old->state())->toBe('purged')->and($old->original_filename)->toBe('')->and($old->sha256)->not->toBeNull()
        ->and(PmMessage::first()->body)->toBeNull();
    $this->actingAs($this->anna)->get('/dm/1')->assertOk()->assertSee('abgelaufen')->assertDontSee('/dm/files/1"', false);
    $this->get('/dm/files/1')->assertForbidden();
});

it('catches up on files that could not be deleted', function () {
    [$file] = pmSend($this, [pmPdf()]);
    DB::table('pm_messages')->update(['body' => null, 'body_purged_at' => now()]);
    Artisan::call('pm:purge-retention');
    Storage::disk('pm')->assertMissing($file->storage_path);
});

it('keeps files while a report is open or evidence exists', function () {
    [$file] = pmSend($this, [pmPdf()]);
    DB::table('pm_message_reports')->insert(['reporter_id' => 2, 'message_id' => 1, 'conversation_id' => 1, 'reason_code' => 'illegal', 'status' => 'open']);
    $this->travel(400)->days();
    Artisan::call('pm:purge-retention');
    Artisan::call('pm:clean-attachments');
    Storage::disk('pm')->assertExists($file->storage_path);

    DB::table('pm_message_reports')->update(['status' => 'resolved']);
    Artisan::call('pm:purge-retention');
    Storage::disk('pm')->assertMissing($file->storage_path);
});

it('deletes orphaned files, but no running upload', function () {
    [$file] = pmSend($this, [pmPdf()]);
    $disk = Storage::disk('pm');
    $disk->put('2026/01/alt', 'x');
    $disk->put('2026/01/neu', 'x');
    touch($disk->path('2026/01/alt'), time() - 2 * 86400);
    touch($disk->path($file->storage_path), time() - 2 * 86400);

    Artisan::call('pm:clean-attachments', ['--dry-run' => true]);
    $disk->assertExists('2026/01/alt');
    Artisan::call('pm:clean-attachments');
    $disk->assertMissing('2026/01/alt')->assertExists(['2026/01/neu', $file->storage_path]);

    // Die Datenbank löscht Zeilen mit dem Konto: die Datei folgt beim nächsten Lauf
    DB::table('pm_message_attachments')->delete();
    Artisan::call('pm:clean-attachments');
    $disk->assertMissing($file->storage_path);

    // Ein abgebrochener Virenscan hinterlässt harte Links: sie hielten gelöschte Dateien am Leben
    $old = storage_path('app/temp/pm-scan-alt-'.getmypid());
    $new = storage_path('app/temp/pm-scan-neu-'.getmypid());
    foreach ([$old, $new] as $dir) {
        File::ensureDirectoryExists($dir);
        file_put_contents("{$dir}/1", 'x');
    }
    touch($old, time() - 2 * 86400);
    Artisan::call('pm:clean-attachments');
    $left = [is_dir($old), is_dir($new)];
    File::deleteDirectory($new);
    expect($left)->toBe([false, true]);

    $commands = collect(Schedule::events())->pluck('command')->implode(' ');
    expect($commands)->toContain('pm:clean-attachments', 'pm:scan-attachments', 'pm:purge-retention');
});

it('treats deleted messages and accounts like the messages themselves', function () {
    [$file] = pmSend($this, [pmPdf()]);
    pmScan();
    $this->delete('/dm/1'); // nur aus Annas Postfach
    Storage::disk('pm')->assertExists($file->storage_path);

    // Gelöschtes Konto: die Nachricht bleibt dem Empfänger, die Datei auch
    $this->anna->delete();
    $this->actingAs($this->bob)->get('/dm/1')->assertOk()->assertSee('Omni-Bot Wiki.pdf');
    $this->get('/dm')->assertOk();
    $this->get('/dm/files/1')->assertOk();

    PmMessage::first()->delete();
    Storage::disk('pm')->assertMissing($file->storage_path);
});

it('shows admins the files and logs every download', function () {
    pmSend($this, [pmPdf()]);
    pmScan();
    $root = pmUser('Root', 'super_admin');
    $this->actingAs($root);
    Filament\Facades\Filament::setCurrentPanel('admin');

    Livewire::test(ViewPmConversation::class, ['record' => 1])->assertOk()->assertSee('Omni-Bot Wiki.pdf')->assertSee('admin-tools/pm-attachments/1');
    expect(PmAdminAccessLog::pluck('action')->all())->toBe(['view_conversation']);

    $response = $this->get('/admin-tools/pm-attachments/1')->assertOk();
    $log = PmAdminAccessLog::latest('id')->first();
    expect($response->headers->get('Content-Security-Policy'))->toContain('sandbox')
        ->and($log->only(['admin_id', 'conversation_id', 'message_id', 'action']))->toEqual(['admin_id' => $root->id, 'conversation_id' => 1, 'message_id' => 1, 'action' => 'view_message'])
        ->and($log->reason)->toContain('attachment #1', PmAttachment::first()->sha256)->not->toContain('Omni-Bot')
        ->and($log->admin_ip)->not->toBeNull();

    // Über den normalen Weg kommt auch ein Admin nicht an fremde Dateien: dort stünde nichts im Protokoll
    $this->get('/dm/files/1')->assertNotFound();
    expect(PmAdminAccessLog::count())->toBe(2);
});

it('puts name, size and checksum into evidence and reports, not the content', function () {
    pmSend($this, [pmPdf('beweis.pdf', 'GEHEIMER-INHALT')]);
    pmScan();
    DB::table('pm_message_reports')->insert(['reporter_id' => 2, 'message_id' => 1, 'conversation_id' => 1, 'reason_code' => 'illegal', 'status' => 'open']);
    $this->actingAs(pmUser('Root', 'super_admin'));
    Filament\Facades\Filament::setCurrentPanel('admin');
    $sha = PmAttachment::first()->sha256;

    Livewire::test(ViewPmConversation::class, ['record' => 1])->callAction('create_snapshot', ['reason' => 'Anzeige'])->assertHasNoActionErrors();
    $snapshot = PmEvidenceSnapshot::first();
    expect($snapshot->verifyIntegrity())->toBeTrue()
        ->and($snapshot->getDataArray()['messages'][0]['attachments'][0])->toMatchArray(['name' => 'beweis.pdf', 'size_bytes' => 24, 'sha256' => $sha, 'virus_scan' => 'clean'])
        ->and($snapshot->snapshot_data)->not->toContain('GEHEIMER-INHALT', PmAttachment::first()->storage_path);

    Livewire::test(EditPmMessageReport::class, ['record' => 1])->assertOk()->assertSee('beweis.pdf')->assertSee($sha);
});

it('tells Discord the number of files, never their names', function () {
    pmSend($this, [pmPdf('geheim-eins.pdf'), pmPdf('geheim-zwei.pdf')]);
    app()->setLocale('de');
    $payload = fn () => StaffDmMessage::single('pm', PmMessage::class, PmMessage::max('id'), $this->anna->id, $this->bob);

    expect(array_column($payload()['embeds'][0]['fields'], 'value', 'name'))->toMatchArray(['Ungelesen' => '1', 'Dateien' => '2'])
        ->and(json_encode($payload()))->not->toContain('geheim');

    DB::table('pm_message_attachments')->delete();
    expect(array_column($payload()['embeds'][0]['fields'], 'name'))->not->toContain('Dateien');
});

it('shows limits, retention and the plain file field next to the upload', function () {
    config(['pm.retention_body_days' => 123]);
    pmSend($this, [pmPdf()]);
    foreach (['/dm/compose', '/dm/1'] as $page) {
        $html = $this->get($page)->assertOk()->assertSee('nach 123 Tagen gelöscht')->assertSee('kein Archiv')->assertSee('60 MB')->assertSee('95 MB')->assertSee('von 1 GB')->getContent();
        expect($html)->toContain('enctype="multipart/form-data"', 'name="files[]"', '.dm_84')
            ->and(preg_match('/<textarea[^>]*required/', $html))->toBe(0);
    }
});

it('loads a long conversation without a query per file', function () {
    $count = function () {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->actingAs($this->bob)->get('/dm/1')->assertOk();
        $this->get('/dm')->assertOk();

        return count(DB::getQueryLog());
    };
    pmSend($this, [pmPdf()]);
    $count(); // füllt die Zwischenspeicher der Seite
    $one = $count();
    foreach (range(1, 5) as $i) {
        pmSend($this, [pmPdf("{$i}.pdf"), pmPng("{$i}.png")]);
    }
    pmScan();
    $count(); // der Zähler ungelesener Nachrichten war geleert
    expect($count())->toBe($one);
});

it('explains an upload that is too big for the web server', function () {
    $server = ['CONTENT_LENGTH' => 10 ** 12, 'HTTP_ACCEPT_LANGUAGE' => 'de'];
    $this->actingAs($this->anna)->call('POST', '/dm', [], ['locale' => 'de'], [], $server)->assertStatus(413)->assertSee('zu groß für eine Übertragung');
    $this->call('POST', '/dm', [], [], [], $server + ['HTTP_ACCEPT' => 'application/json'])->assertStatus(413);
});

it('keeps attachments out of the api, sitemap and search', function () {
    $found = [];
    foreach ([base_path('routes/api.php'), ...glob(app_path('Http/Controllers/Api/*.php')), ...glob(app_path('Console/Commands/*itemap*.php')), ...glob(app_path('Http/Controllers/Frontend/Search*.php'))] as $file) {
        if (Str::contains(file_get_contents($file), ['PmAttachment', 'PmMessage', 'pm_message'])) {
            $found[] = $file;
        }
    }
    expect($found)->toBe([])->and(class_uses_recursive(PmAttachment::class))->not->toHaveKey('Laravel\Scout\Searchable');
});
