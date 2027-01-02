<?php

use App\Filament\Pages\Handbook as HandbookPage;
use App\Filament\Resources\FileResource\Pages\EditFile;
use App\Filament\Resources\FileResource\Pages\ListFiles;
use App\Filament\Widgets\PendingUploadsWidget;
use App\Http\Middleware\TrackUserActivity;
use App\Models\File;
use App\Models\HandbookRevision;
use App\Models\User;
use App\Support\FileReview;
use App\Support\Handbook;
use App\Support\HandbookText;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    createFileTables();
    Schema::table('files', function (Blueprint $t) {
        $t->boolean('virus_scanned')->default(false);
        $t->boolean('virus_clean')->nullable();
        $t->string('virus_scan_result')->nullable();
        $t->text('rejection_reason')->nullable();
        $t->integer('reviewed_by')->nullable();
        $t->timestamp('reviewed_at')->nullable();
        $t->text('description_html')->nullable();
        $t->text('notice_translations')->nullable();
        $t->boolean('has_historical_symbols')->default(false);
    });
    Schema::table('categories', fn (Blueprint $t) => $t->boolean('is_visible')->default(true));
    Schema::create('users', function (Blueprint $t) {
        $t->id();
        foreach (['name', 'email', 'locale', 'avatar', 'password', 'notification_preferences'] as $c) {
            $t->text($c)->nullable();
        }
        $t->boolean('is_active')->default(true);
        $t->boolean('is_trusted_uploader')->default(false);
        $t->integer('total_uploads')->default(0);
        $t->timestamps();
        $t->softDeletes();
    });
    if (! Schema::hasTable('roles')) {
        (require collect(glob(database_path('migrations/*create_permission_tables.php')))->first())->up();
    }
    (require database_path('migrations/2027_01_02_160000_create_handbook_revisions_table.php'))->up();
    DB::table('categories')->insert([['id' => 1, 'slug' => 'et', 'name' => 'ET', 'parent_id' => null], ['id' => 10, 'slug' => 'maps', 'name' => 'Maps', 'parent_id' => 1]]);
    Queue::fake();
    Http::fake();
    Storage::fake('s3');
    $this->mock(App\Services\SocialMedia\SocialMediaService::class)->shouldIgnoreMissing();
    $this->withoutMiddleware(TrackUserActivity::class);
    Filament::setCurrentPanel('admin');

    // Genau die Rechte der Live-Seite: kein Löschen
    Role::create(['name' => 'admin']);
    $role = Role::create(['name' => 'moderator']);
    foreach (['view_any_file', 'view_file', 'create_file', 'update_file', 'view_any_report'] as $right) {
        $role->givePermissionTo(Permission::findOrCreate($right));
    }
    $this->moderator = (new User)->forceFill(['name' => 'Mo', 'email' => 'mo@example.org', 'locale' => 'de']);
    $this->moderator->saveQuietly();
    $this->moderator->assignRole('moderator');
    $this->player = (new User)->forceFill(['name' => 'Pia', 'email' => 'pia@example.org', 'locale' => 'fr']);
    $this->player->saveQuietly();
    $this->file = function (array $with = []): File {
        $id = DB::table('files')->insertGetId($with + ['title' => 'Frostwerk', 'slug' => 'frostwerk-'.Str::random(6), 'category_id' => 10, 'user_id' => $this->player->id, 'game' => 'ET', 'status' => 'pending',
            'file_name' => 'frostwerk.pk3', 'file_path' => 'files/2027/01/a.pk3', 'file_hash' => Str::random(20), 'virus_scanned' => true, 'virus_clean' => true, 'created_at' => now()]);

        return File::find($id);
    };
    $this->actingAs($this->moderator);
    app()->setLocale('de');
});

// ---------------------------------------------------------------- Seite

it('shows the handbook to the team only', function () {
    Livewire::test(HandbookPage::class)->assertOk()->assertSee('Schnellstart');
    expect(Handbook::canEdit($this->player))->toBeFalse()->and(Handbook::canEdit(null))->toBeFalse();

    $this->actingAs($this->player);
    Livewire::test(HandbookPage::class)->assertForbidden();
});

it('uses the language of the user and English for all others', function () {
    expect(Handbook::localeFor($this->moderator))->toBe('de')
        ->and(Handbook::localeFor((new User)->forceFill(['locale' => 'pl'])))->toBe('en')
        ->and(Handbook::localeFor((new User)->forceFill(['locale' => 'fr'])))->toBe('fr');
    Livewire::withQueryParams(['lang' => 'fr', 'chapter' => 'reject'])->test(HandbookPage::class)->assertSee('Rejeter un fichier');
    Livewire::withQueryParams(['lang' => '../x', 'chapter' => 'gibt-es-nicht'])->test(HandbookPage::class)->assertOk()->assertSee('Schnellstart');
});

it('has the same chapters, pictures and steps in all three languages', function () {
    $shape = fn (string $text) => [preg_match_all('/^## /m', $text), preg_match_all('/^### /m', $text), preg_match_all('/^\d+\. /m', $text)];
    $pictures = fn (string $text) => preg_match_all('/!\[[^\]]+\]\(picture:([a-z0-9-]+)\)/', $text, $m) ? $m[1] : [];
    expect(array_keys(Handbook::chapters()))->toHaveCount(11);
    foreach (Handbook::chapters() as $chapter => $file) {
        $en = Handbook::original($chapter, 'en');
        foreach (['de', 'fr'] as $l) {
            $text = Handbook::original($chapter, $l);
            expect(is_file(resource_path("handbook/{$l}/".basename($file))))->toBeTrue("{$l}/{$chapter}")
                ->and($pictures($text))->toBe($pictures($en), "{$l}/{$chapter}")
                ->and($shape($text))->toBe($shape($en), "{$l}/{$chapter}");
        }
        foreach (array_keys(Handbook::LOCALES) as $l) {
            $html = Handbook::render(Handbook::original($chapter, $l), $l)->html;
            expect($html)->not->toContain('hb-missing')->not->toContain('[[')->not->toContain('href="#"');
            foreach ($pictures(Handbook::original($chapter, $l)) as $name) {
                $path = public_path("images/handbook/{$l}/{$name}.webp");
                expect(is_file($path))->toBeTrue($path)->and(filesize($path))->toBeLessThan(250 * 1024);
            }
            // Verweise auf andere Kapitel müssen stimmen
            preg_match_all('/\(handbook:([a-z-]+)\)/', Handbook::original($chapter, $l), $m);
            expect(array_diff($m[1], array_keys(Handbook::chapters())))->toBe([]);
        }
    }
});

it('needs no picture that no chapter shows', function () {
    $used = collect(Handbook::chapters())->keys()->flatMap(fn ($c) => preg_match_all('/picture:([a-z0-9-]+)/', Handbook::original($c, 'en'), $m) ? $m[1] : [])->unique()->sort()->values()->all();
    $there = collect(glob(public_path('images/handbook/en/*.webp')))->map(fn ($p) => basename($p, '.webp'))->sort()->values()->all();
    expect($there)->toBe($used);
});

it('shows the real rights of the role', function () {
    $html = Handbook::render("[[rights]]\n", 'de')->html;
    expect($html)->toContain('Dateien')->toContain('ja')->toContain('nein');
    $row = fn () => Str::of(Handbook::expand("[[rights]]\n", 'de'))->explode("\n")->first(fn ($l) => str_contains($l, 'Dateien'));
    expect(substr_count($row(), 'ja'))->toBe(3);
    Role::findByName('moderator')->givePermissionTo(Permission::findOrCreate('delete_file'));
    expect(substr_count($row(), 'ja'))->toBe(4);
});

it('never runs code from a chapter', function () {
    $html = HandbookText::from("<script>alert(1)</script>\n\n[a](javascript:alert(1)) [b](data:text/html,x) ![x](https://example.org/x.png) ![y](/images/../.env.png) <img src=x onerror=alert(1)>", 'en')->html;
    expect($html)->not->toContain('<script')->not->toContain('javascript:')->not->toContain('data:text')->not->toContain('<img')->toContain('&lt;script&gt;');
});

it('finds words in all chapters', function () {
    expect(Handbook::search('fertiger grund', 'de')->pluck('chapter')->all())->toContain('reject')
        ->and(Handbook::search('verifie', 'fr'))->not->toBeEmpty()
        ->and(Handbook::search('gibtesnichtxyz', 'de'))->toBeEmpty()
        ->and(Handbook::search('<', 'de'))->toBeEmpty();
    Livewire::test(HandbookPage::class)->set('search', 'CD-Key')->assertSeeHtml('data-hb="results"');
});

it('prints one chapter or the whole book', function () {
    Livewire::withQueryParams(['lang' => 'de', 'chapter' => 'checklist', 'print' => 'chapter'])->test(HandbookPage::class)->assertSee('Vor jeder Freigabe')->assertDontSee('Im Handbuch suchen');
    Livewire::withQueryParams(['lang' => 'de', 'print' => 'all'])->test(HandbookPage::class)->assertSee('Vor jeder Freigabe')->assertSee('Die fünf Prüfungen');
});

// ---------------------------------------------------------------- Bearbeiten und Verlauf

it('keeps every old text and can bring it back', function () {
    $page = Livewire::withQueryParams(['lang' => 'de', 'chapter' => 'discord'])->test(HandbookPage::class);
    $page->call('edit')->set('data.body', "# Neu\n\nErster Text")->call('preview')->assertSee('Erster Text')->call('save')->assertHasNoErrors();
    $page->call('edit')->set('data.body', "# Neu\n\nZweiter Text")->call('save');

    expect(HandbookRevision::pluck('kind')->all())->toBe(['original', 'edit', 'edit'])
        ->and(HandbookRevision::orderByDesc('id')->first()->user_id)->toBe($this->moderator->id)
        ->and(Handbook::text('discord', 'de'))->toContain('Zweiter Text')
        ->and(Handbook::text('discord', 'en'))->toBe(Handbook::original('discord', 'en'));

    $page->call('restoreRevision', HandbookRevision::where('body', 'like', '%Erster%')->value('id'));
    expect(Handbook::text('discord', 'de'))->toContain('Erster Text');
    $page->call('resetChapter');
    expect(Handbook::text('discord', 'de'))->toBe(Handbook::original('discord', 'de'))->and(HandbookRevision::count())->toBe(5);
});

it('does not overwrite the text of a colleague', function () {
    $page = Livewire::withQueryParams(['lang' => 'de', 'chapter' => 'discord'])->test(HandbookPage::class)->call('edit');
    expect(Handbook::save('discord', 'de', "# Schneller\n\nx", $this->moderator->id, null))->toBe('saved');
    $page->set('data.body', "# Langsamer\n\ny")->call('save')->assertSet('editing', true);
    expect(Handbook::text('discord', 'de'))->toContain('Schneller');
});

it('only touches revisions of the open chapter', function () {
    Handbook::save('discord', 'de', "# Anders\n\nx", null, null);
    Livewire::withQueryParams(['lang' => 'de', 'chapter' => 'edit'])->test(HandbookPage::class)->call('restoreRevision', HandbookRevision::max('id'))->assertNotFound();
    expect(HandbookRevision::count())->toBe(2);
});

it('says when the original has changed and never overwrites', function () {
    Handbook::save('discord', 'de', "# Unser Text\n\nx", $this->moderator->id, null);
    $page = Livewire::withQueryParams(['lang' => 'de', 'chapter' => 'discord'])->test(HandbookPage::class)->assertDontSeeHtml('data-hb="outdated"');
    HandbookRevision::where('kind', 'edit')->update(['base_hash' => sha1('ein älteres Original')]);
    $page->call('$refresh')->assertSeeHtml('data-hb="outdated"')->assertSee('Unser Text');
    $page->call('acceptOriginal')->assertDontSeeHtml('data-hb="outdated"')->assertSee('Unser Text');
});

// ---------------------------------------------------------------- Prüfen, freigeben, ablehnen

it('approves a clean file but never one with a virus find', function () {
    $clean = ($this->file)();
    $found = ($this->file)(['virus_clean' => false, 'virus_scan_result' => 'Eicar']);
    Livewire::test(ListFiles::class)->assertOk()->callTableAction('approve', $clean)->callTableAction('approve', $found);
    expect($clean->fresh()->status)->toBe('approved')->and($clean->fresh()->published_at)->not->toBeNull()
        ->and($clean->fresh()->reviewed_by)->toBe($this->moderator->id)->and($found->fresh()->status)->toBe('pending');
});

it('leaves virus finds out when approving several files', function () {
    $files = [($this->file)(), ($this->file)(['virus_clean' => false, 'virus_scan_result' => 'Eicar']), ($this->file)(['status' => 'rejected'])];
    Livewire::test(ListFiles::class)->callTableBulkAction('bulk_approve', $files);
    expect(array_map(fn ($f) => $f->fresh()->status, $files))->toBe(['approved', 'pending', 'rejected']);
});

it('offers ready-made reasons in the language of the uploader', function () {
    $file = ($this->file)();
    Livewire::test(EditFile::class, ['record' => $file->slug])->mountAction('reject')
        ->set('mountedActions.0.data.template', 'broken')
        ->assertSet('mountedActions.0.data.rejection_reason', __('review.reason.broken.text', locale: 'fr'))
        ->callMountedAction()->assertHasNoActionErrors();
    expect($file->fresh()->status)->toBe('rejected')->and($file->fresh()->rejection_reason)->toBe(__('review.reason.broken.text', locale: 'fr'));

    $german = ($this->file)(['user_id' => $this->moderator->id]);
    expect(FileReview::reasonLocale([$german->load('user')]))->toBe('de')->and(FileReview::reasonLocale([$german, $file->load('user')]))->toBe('en');
});

it('needs a reason to reject', function () {
    $file = ($this->file)();
    Livewire::test(ListFiles::class)->callTableAction('reject', $file, ['rejection_reason' => ''])->assertHasTableActionErrors(['rejection_reason']);
    expect($file->fresh()->status)->toBe('pending');
});

it('opens the check panel with virus state and contents', function () {
    $file = ($this->file)(['virus_clean' => false, 'virus_scan_result' => 'Eicar', 'extracted_metadata' => json_encode(['file_list' => [['name' => 'tool.exe', 'size' => 5], ['name' => 'etmain/pak0.pk3', 'size' => 9]]])]);
    expect(FileReview::contents($file))->toMatchArray(['count' => 2, 'programs' => ['tool.exe'], 'originals' => ['pak0.pk3']]);
    $html = view('filament.files.review', ['file' => $file])->render();
    expect($html)->toContain('Virus gefunden')->toContain('tool.exe')->not->toContain('data-review="download"');
});

it('lets the team download a waiting file for checking, but no virus and nobody else', function () {
    $url = fn (File $f) => route('admin.file-check.download', $f->id);
    Storage::disk('s3')->put('files/2027/01/a.pk3', 'x');
    $file = ($this->file)();
    expect($this->get($url($file))->status())->toBeIn([200, 302]);
    $this->get($url(($this->file)(['virus_clean' => false])))->assertNotFound();
    $this->actingAs($this->player)->get($url($file))->assertForbidden();
});

it('links the help buttons to existing chapters', function () {
    $file = ($this->file)();
    Livewire::test(ListFiles::class)->assertActionHasUrl('handbook', HandbookPage::url('quick-start'));
    Livewire::test(EditFile::class, ['record' => $file->slug])->assertActionHasUrl('handbook', HandbookPage::url('edit'))->assertActionHidden('delete');
});

// ---------------------------------------------------------------- Grenzen der Rolle moderator

it('blocks a virus find in the edit form too, only an admin can clear it', function () {
    $file = ($this->file)(['virus_clean' => false, 'virus_scan_result' => 'INFECTED: Eicar']);
    Livewire::test(EditFile::class, ['record' => $file->slug])
        ->assertFormFieldIsDisabled('virus_clean')
        ->set('data.virus_clean', true)->set('data.status', 'approved')->call('save')->assertHasFormErrors(['status']);
    expect($file->fresh()->status)->toBe('pending')->and($file->fresh()->virus_clean)->toBeFalse();

    $admin = (new User)->forceFill(['name' => 'Ada', 'email' => 'ada@example.org']);
    $admin->saveQuietly();
    $this->actingAs($admin->assignRole('admin'));
    Livewire::test(EditFile::class, ['record' => $file->slug])->set('data.virus_clean', true)->set('data.status', 'approved')->call('save')->assertHasNoFormErrors();
    expect($file->fresh()->status)->toBe('approved');
});

it('uses the same rules for the buttons on the start page', function () {
    [$clean, $found] = [($this->file)(), ($this->file)(['virus_clean' => false, 'virus_scan_result' => 'Eicar'])];
    Livewire::test(PendingUploadsWidget::class)->callTableAction('approve', $clean)->callTableAction('approve', $found);
    expect($clean->fresh()->status)->toBe('approved')->and($found->fresh()->status)->toBe('pending');

    Role::findByName('moderator')->revokePermissionTo('update_file');
    $this->actingAs($this->moderator->fresh());
    expect(PendingUploadsWidget::canView())->toBeFalse();
});

it('never lets a moderator delete files, not even several at once', function () {
    $file = ($this->file)();
    Livewire::test(ListFiles::class)->assertTableBulkActionHidden('delete')
        ->set('selectedTableRecords', [$file->getKey()])->call('mountAction', 'delete', [], ['table' => true, 'bulk' => true])->call('callMountedAction');
    Livewire::test(EditFile::class, ['record' => $file->slug])->assertActionHidden('delete');
    expect($file->fresh())->not->toBeNull();
});

it('keeps areas without their own rights for admins', function (string $resource) {
    expect($resource::canAccess())->toBeFalse();
    Livewire::test($resource::getPages()['index']->getPage())->assertForbidden();
    isset($resource::getPages()['create']) && Livewire::test($resource::getPages()['create']->getPage())->assertForbidden();
    $this->actingAs(tap((new User)->forceFill(['name' => 'Ada', 'email' => 'ada@example.org']))->saveQuietly()->assignRole('admin'));
    expect($resource::canAccess())->toBeTrue();
})->with([
    App\Filament\Resources\NdaTemplateResource::class, App\Filament\Resources\NdaInvitationResource::class, App\Filament\Resources\RelayNodeResource::class,
]);

it('has a right for every area a moderator can open', function () {
    foreach (Filament::getPanel('admin')->getResources() as $resource) {
        if (str_contains($resource, 'Wayback')) {
            continue; // das Web-Archiv ist für das ganze Team offen
        }
        expect($resource::canAccess() && ! Gate::getPolicyFor($resource::getModel()))->toBeFalse($resource);
    }
});

it('separates a version on the edit page', function () {
    [$a, $b] = [($this->file)(), ($this->file)(['title' => 'Frostwerk 2'])];
    App\Support\FileFamily::join($b->id, [$a->id, $b->id]);
    Livewire::test(EditFile::class, ['record' => $a->slug])->callAction('leave_family')->assertActionHidden('leave_family');
    expect($a->fresh()->family_id)->toBeNull();
});

it('does not crash on odd addresses or odd Markdown', function () {
    $page = Livewire::withQueryParams(['lang' => 'de', 'chapter' => 'discord'])->test(HandbookPage::class)->call('edit');
    $page->set('data.body', str_repeat('x', Handbook::MAX_LENGTH + 1))->call('save')->assertHasErrors('data.body');
    expect(HandbookRevision::count())->toBe(0);
    $html = Handbook::render('![x" onerror="alert(1)](picture:login) [a](JaVaScRiPt:alert(1)) [b](&#106;avascript:alert(1)) [c](vbscript:x) <javascript:alert(1)> [d](site:"onclick="x)', 'de')->html;
    expect($html)->not->toMatch('/<[^>]*\son\w+="/')->not->toMatch('/href="\s*(java|vb)script/i');
    $start = microtime(true);
    foreach (['*a_ ', '[', '![a](', '> ', '`', '|a', '- ', '<a '] as $bad) {
        Handbook::render(substr(str_repeat($bad, Handbook::MAX_LENGTH), 0, Handbook::MAX_LENGTH), 'de');
    }
    expect(microtime(true) - $start)->toBeLessThan(20);
});

it('keeps the pages for claims closed for normal users', function () {
    $this->actingAs($this->player)->get(route('tracker.admin.claims'))->assertForbidden();
    $routes = collect(Route::getRoutes()->getRoutesByName())->filter(fn ($r, $name) => str_starts_with($name, 'tracker.admin.'));
    expect($routes)->toHaveCount(4)->each(fn ($r) => $r->gatherMiddleware()->toContain('can:update_tracker::claim'));
});

it('offers no buttons to change users, comments or wiki articles to a role that may only look', function () {
    foreach (['user', 'comment', 'wiki::article'] as $subject) {
        Role::findByName('moderator')->givePermissionTo(Permission::findOrCreate("view_any_{$subject}"));
    }
    Schema::table('users', function (Blueprint $t) {
        $t->integer('spam_score')->nullable();
        $t->timestamp('spam_checked_at')->nullable();
        $t->timestamp('last_login_at')->nullable();
    });
    Schema::create('comments', function (Blueprint $t) {
        $t->id();
        $t->integer('user_id');
        $t->string('commentable_type');
        $t->integer('commentable_id');
        $t->text('body');
        $t->boolean('is_approved');
        $t->timestamps();
        $t->softDeletes();
    });
    $this->actingAs($this->moderator->fresh());

    $users = Livewire::test(App\Filament\Resources\UserResource\Pages\ListUsers::class)->assertOk()
        ->assertTableActionHidden('spamCheck', $this->player)->assertTableBulkActionHidden('deactivate')->assertTableBulkActionHidden('activate');
    $users->set('selectedTableRecords', [$this->player->id])->call('mountAction', 'deactivate', [], ['table' => true, 'bulk' => true])->call('callMountedAction');
    expect((bool) $this->player->fresh()->is_active)->toBeTrue();

    $id = DB::table('comments')->insertGetId(['user_id' => $this->player->id, 'commentable_type' => File::class, 'commentable_id' => ($this->file)()->id, 'body' => 'x', 'is_approved' => false]);
    Livewire::test(App\Filament\Resources\CommentResource\Pages\ListComments::class)->assertOk()
        ->assertTableActionHidden('approve', App\Models\Comment::find($id))->assertTableBulkActionHidden('approve_all');
});

it('shows a file that waits for the scan as not yet checked', function () {
    $file = ($this->file)(['virus_clean' => null, 'virus_scan_result' => App\Support\ClamAv::WAITING]);
    expect(FileReview::virusState($file->fresh()))->toBe('open');
    $file->update(['virus_scan_result' => 'Scan error: kaputt']);
    expect(FileReview::virusState($file->fresh()))->toBe('error');
});
