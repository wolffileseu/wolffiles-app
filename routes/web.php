<?php

require __DIR__.'/wolfdos.php';

// ===== Wolffiles Wayback (Archiv alter Websites) =====
(function () {
    $wb = \App\Http\Controllers\WaybackController::class;
    $noSession = [
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \App\Http\Middleware\TrackUserActivity::class,
        \App\Http\Middleware\SetLocale::class,
    ];
    // Übersicht im normalen Layout auf wolffiles.eu/wayback (Sprache, Menü, Login wie überall)
    Route::get('/wayback', [$wb, 'index'])->name('wayback.home');
    $routes = function () use ($wb) {
        Route::get('/{host}/{path?}', [$wb, 'show'])->where('host', '[A-Za-z0-9.-]+\\.[A-Za-z]{2,}')->where('path', '.*')->name('show');
    };
    if ($domain = \App\Services\Wayback\WaybackUrl::domain()) {
        Route::domain($domain)->get('/', fn () => redirect()->away(\App\Services\Wayback\WaybackUrl::home(), 301))->withoutMiddleware($noSession)->name('wayback.domain-root');
        Route::domain($domain)->name('wayback.')->withoutMiddleware($noSession)->group($routes);
    } else {
        Route::prefix('wayback')->name('wayback.')->withoutMiddleware($noSession)->group($routes);
    }
})();

// Online-Zähler: nur Browser, die JavaScript ausführen, zählen als Besucher
Route::post('/online-ping', function (\Illuminate\Http\Request $request) {
    if (! preg_match('/bot|crawl|spider|scrap|headless/i', (string) $request->userAgent())) {
        \App\Http\Middleware\TrackUserActivity::markOnline($request);
    }

    return response()->noContent()->header('Cache-Control', 'no-store');
})->middleware('throttle:20,1')->name('online.ping');

Route::domain('bug.wolffiles.eu')->name('bug.')->group(function () {
    $c = \App\Http\Controllers\BugTracker\BugTrackerController::class;

    Route::get('/',                                    [$c, 'index'])->name('index');
    Route::get('/project/{slug}',                      [$c, 'project'])->name('project');
    Route::get('/{projectSlug}/{number}',              [$c, 'show'])
        ->where('number', '[0-9]{1,18}')->name('show');

    Route::middleware('auth')->group(function () use ($c) {
        Route::get('/new/{projectSlug?}',              [$c, 'create'])->name('create');
        Route::post('/new',                            [$c, 'store'])->name('store');
        Route::post('/{projectSlug}/{number}/comment', [$c, 'comment'])
            ->where('number', '[0-9]{1,18}')->name('comment');
    });
});

use App\Http\Controllers\Frontend\HomeController;
use App\Http\Controllers\Frontend\FileController;
use App\Http\Controllers\Frontend\CategoryController;
use App\Http\Controllers\Frontend\PageController;
use App\Http\Controllers\Frontend\LuaScriptController;
use App\Http\Controllers\Frontend\PostController;
use App\Http\Controllers\Frontend\CommentController;
use App\Http\Controllers\Frontend\FileListController;
use App\Http\Controllers\Frontend\ProfileController;
use App\Http\Controllers\Frontend\StatisticsController;
use App\Http\Controllers\Frontend\ReportController;
use App\Http\Controllers\Frontend\RssFeedController;
use App\Http\Controllers\Frontend\ContactController;
use App\Http\Controllers\Frontend\SitemapController;
use App\Http\Controllers\Frontend\SearchController;
use App\Http\Controllers\Frontend\NotificationController;
use App\Http\Controllers\Frontend\DmController;
use App\Http\Controllers\Frontend\TrackerController;
use App\Http\Controllers\Frontend\DemoController;
use App\Http\Controllers\Frontend\DonationController;
use App\Http\Controllers\FastDlController;
use App\Http\Controllers\Frontend\ClanFastDlController;
use App\Http\Controllers\Auth\DiscordController;
use App\Http\Controllers\Api\EasterEggController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Frontend\WikiController;
use App\Http\Controllers\Admin\WikiMediaController;
use App\Http\Controllers\Frontend\PmAttachmentController;
use App\Http\Controllers\Frontend\TutorialController;
use App\Http\Controllers\Frontend\CampaignCreatorController;
use App\Http\Controllers\Frontend\OmnibotController;

Route::prefix('tools')->name('tools.')->group(function () {
    Route::get('/campaign-creator', [CampaignCreatorController::class, 'index'])->name('campaign-creator');
    // Jeder Buchstabe sucht neu: zählt nicht als Seitenaufruf
    Route::get('/campaign-creator/search-maps', [CampaignCreatorController::class, 'searchMaps'])->middleware('throttle:90,1,campaign-maps')->withoutMiddleware(\App\Http\Middleware\TrackUserActivity::class)->name('campaign-creator.search-maps');
    Route::get("/nickname-generator", [\App\Http\Controllers\Frontend\NicknameGeneratorController::class, "index"])->name("nickname-generator");
    Route::get('/omni-bot', [OmnibotController::class, 'index'])->name('omnibot');
    Route::get('/omni-bot/download/{map}', [OmnibotController::class, 'download'])->middleware('throttle:60,1,omnibot')->name('omnibot.download');
    Route::get('/omni-bot/download-all', [OmnibotController::class, 'downloadAll'])->middleware('throttle:10,1,omnibot-all')->name('omnibot.download-all');
    Route::post('/omni-bot/selection', [OmnibotController::class, 'selection'])->middleware('throttle:240,1,omnibot-selection')->name('omnibot.selection');
});

// Wiki (public)
Route::get('/wiki', [WikiController::class, 'index'])->name('wiki.index');
// Wiki Special Pages — MÜSSEN vor /wiki/{slug} stehen, sonst Catch-all-Konflikt!
Route::get('/wiki/special/recent',          [WikiController::class, 'recentChanges'])->name('wiki.special.recent');
Route::get('/wiki/special/random',          [WikiController::class, 'randomPage'])->name('wiki.special.random');
Route::get('/wiki/special/all',             [WikiController::class, 'allPages'])->name('wiki.special.all');
Route::get('/wiki/special/categories',      [WikiController::class, 'categories'])->name('wiki.special.categories');
Route::get('/wiki/special/links-to/{slug}', [WikiController::class, 'whatLinksHere'])->name('wiki.special.whatlinkshere');

// Wiki Talk-Pages
Route::get('/wiki/{slug}/talk',                            [WikiController::class, 'talk'])->name('wiki.talk');
Route::middleware('auth')->group(function () {
    Route::get('/wiki/{slug}/talk/new',                    [WikiController::class, 'newThreadForm'])->name('wiki.talk.new');
    Route::post('/wiki/{slug}/talk',                       [WikiController::class, 'storeThread'])->name('wiki.talk.store');
    Route::post('/wiki/{slug}/talk/{thread}/reply',        [WikiController::class, 'reply'])->where('thread', '[0-9]{1,18}')->name('wiki.talk.reply');
    Route::post('/wiki/{slug}/talk/{thread}/resolve',      [WikiController::class, 'toggleResolve'])->where('thread', '[0-9]{1,18}')->name('wiki.talk.resolve');
    Route::post('/wiki/{slug}/talk/{thread}/pin',          [WikiController::class, 'togglePin'])->where('thread', '[0-9]{1,18}')->name('wiki.talk.pin');
    Route::delete('/wiki/{slug}/talk/{thread}',            [WikiController::class, 'deleteThread'])->where('thread', '[0-9]{1,18}')->name('wiki.talk.delete');
    Route::delete('/wiki/{slug}/talk/msg/{message}',       [WikiController::class, 'deleteMessage'])->where('message', '[0-9]{1,18}')->name('wiki.talk.delete_msg');
});

Route::get('/wiki/{slug}', [WikiController::class, 'show'])->name('wiki.show');
Route::get('/wiki/{slug}/history', [WikiController::class, 'history'])->name('wiki.history');
Route::get('/wiki/{slug}/diff/{rev1}/{rev2}', [WikiController::class, 'diff'])->where(['rev1' => '[0-9]{1,18}', 'rev2' => '[0-9]{1,18}'])->name('wiki.diff');
Route::post('/wiki/{slug}/restore/{rev}', [WikiController::class, 'restore'])->middleware('auth')->where('rev', '[0-9]{1,18}')->name('wiki.restore');

// ---- Wiki-Media (Admin + Moderator: Upload / Pool / Delete) ----
// Admin-Check passiert im Controller-Constructor (siehe WikiMediaController)
// Admin: Datei eines Eintrags austauschen (Multipart-Upload direkt nach S3)
Route::get('admin-tools/files/{file:id}/check', \App\Http\Controllers\Admin\FileCheckController::class)->middleware('auth')->name('admin.file-check.download');
Route::middleware(['auth'])->prefix('admin-tools/files/{file:id}')->name('admin.file-replace.')->group(function () {
    Route::get('/replace', [\App\Http\Controllers\Admin\FileReplaceController::class, 'show'])->name('show');
    Route::post('/replace', [\App\Http\Controllers\Admin\FileReplaceController::class, 'store'])->name('store');
});

// Admin: Anhang einer privaten Nachricht, wird protokolliert
Route::middleware(['auth'])->get('admin-tools/pm-attachments/{attachment}', [PmAttachmentController::class, 'adminDownload'])->whereNumber('attachment')->name('admin.pm-attachment');

// Admin: Symbol-Prüfung. Ohne Besucherzählung und Website-Sprache, sonst schreibt jedes Vorschaubild mit
Route::middleware(['auth'])->withoutMiddleware([\App\Http\Middleware\TrackUserActivity::class, \App\Http\Middleware\SetLocale::class])
    ->prefix('admin-tools/symbol-review')->name('symbol-review.')->controller(\App\Http\Controllers\Admin\SymbolReviewController::class)->group(function () {
        Route::get('/list', 'list')->name('list');
        Route::get('/items', 'items')->name('items');
        Route::get('/files', 'files')->name('files');
        Route::post('/decide', 'decide')->name('decide');
        Route::get('/{size}/{id}', 'image')->whereIn('size', ['thumb', 'preview'])->where('id', '[0-9]{1,18}')->name('image');
    });

Route::middleware(['auth'])->prefix('admin/wiki-media')->name('admin.wiki-media.')->group(function () {
    Route::post('/upload',    [WikiMediaController::class, 'upload'])->name('upload');
    Route::get('/pool',       [WikiMediaController::class, 'pool'])->name('pool');
    Route::delete('/{media}', [WikiMediaController::class, 'destroy'])->name('destroy');
});

// Admin auf eigener Subdomain (ADMIN_DOMAIN): alte Links /admin/... dorthin umleiten
if (\App\Support\AdminUrl::domain()) {
    Route::get('/admin/{path?}', function (\Illuminate\Http\Request $request, ?string $path = null) {
        $qs = $request->getQueryString();

        return redirect()->away(\App\Support\AdminUrl::to($path ?? '') . ($qs ? '?' . $qs : ''), 301);
    })->where('path', '^(?!wiki-media(/|$)).*')->name('admin.legacy-redirect');
}


// Wiki (auth required)
Route::middleware('auth')->group(function () {
    Route::get('settings/privacy/download-export', [\App\Http\Controllers\PrivacyExportController::class, 'download'])->name('settings.privacy.download');
    Route::get('settings/privacy', \App\Livewire\Settings\Privacy::class)->name('settings.privacy');
    Route::get('/wiki-create', [WikiController::class, 'create'])->name('wiki.create');
    Route::post('/wiki', [WikiController::class, 'store'])->name('wiki.store');
    Route::get('/wiki/{wikiArticle}/edit', [WikiController::class, 'edit'])->name('wiki.edit');
    Route::put('/wiki/{wikiArticle}', [WikiController::class, 'update'])->name('wiki.update');
});

// Tutorials (public)
Route::get('/tutorials', [TutorialController::class, 'index'])->name('tutorials.index');
Route::get('/tutorials/{slug}', [TutorialController::class, 'show'])->name('tutorials.show');

// Tutorials (auth required)
Route::middleware('auth')->group(function () {
    Route::get('settings/privacy/download-export', [\App\Http\Controllers\PrivacyExportController::class, 'download'])->name('settings.privacy.download');
    Route::get('settings/privacy', \App\Livewire\Settings\Privacy::class)->name('settings.privacy');
    Route::get('/tutorial-create', [TutorialController::class, 'create'])->name('tutorials.create');
    Route::post('/tutorials', [TutorialController::class, 'store'])->name('tutorials.store');
    Route::post('/tutorials/{tutorial}/vote', [TutorialController::class, 'vote'])->name('tutorials.vote');
});

// Home
Route::get('/', [HomeController::class, 'index'])->name('home');

// ===== Demos =====
Route::get('/demos', [DemoController::class, 'index'])->name('demos.index');
Route::get('/demos/{demo}', [DemoController::class, 'show'])->name('demos.show');
Route::get('/demos/{demo}/viewer', [DemoController::class, 'viewer'])->name('demos.viewer');
Route::get('/demos/{demo}/download', [DemoController::class, 'download'])->name('demos.download');

Route::middleware('auth')->group(function () {
    Route::get('settings/privacy/download-export', [\App\Http\Controllers\PrivacyExportController::class, 'download'])->name('settings.privacy.download');
    Route::get('settings/privacy', \App\Livewire\Settings\Privacy::class)->name('settings.privacy');
    Route::get('/demo/upload', [DemoController::class, 'upload'])->name('demos.upload');
    Route::post('/demo/upload', [DemoController::class, 'store'])->name('demos.store');
});

// Files
Route::get('/files', [FileController::class, 'index'])->name('files.index');
// Versteckter Komplett-Archiv-Download (Token im Admin unter Settings → Full Archive)
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/archive/{token}', [\App\Http\Controllers\Frontend\FullArchiveController::class, 'show'])->name('archive.full');
    Route::get('/archive/{token}/download', [\App\Http\Controllers\Frontend\FullArchiveController::class, 'download'])->name('archive.full.download');
});
Route::get('/files/{file}', [FileController::class, 'show'])->name('files.show');
Route::get('/files/{file}/download', [FileController::class, 'download'])->name('files.download');
Route::get('/files/{file}/stream', [\App\Http\Controllers\Frontend\FileController::class, 'stream'])->name('files.stream');
Route::get('/files/{file}/scrub.vtt', [\App\Http\Controllers\Frontend\FileController::class, 'scrubVtt'])->name('files.scrub-vtt');

// Categories
Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
Route::get('/categories/{category}', [CategoryController::class, 'show'])->name('categories.show');

// LUA Scripts
Route::get('/lua', [LuaScriptController::class, 'index'])->name('lua.index');

// LUA Upload (muss VOR {luaScript} stehen!)
Route::middleware('auth')->group(function () {
    Route::get('settings/privacy/download-export', [\App\Http\Controllers\PrivacyExportController::class, 'download'])->name('settings.privacy.download');
    Route::get('settings/privacy', \App\Livewire\Settings\Privacy::class)->name('settings.privacy');
    Route::get('/lua/upload', [LuaScriptController::class, 'upload'])->name('lua.upload');
    Route::post('/lua/upload', [LuaScriptController::class, 'store'])->name('lua.store');
});

// Erweiterte Suche
Route::get('/search', [SearchController::class, 'index'])->name('search');



Route::get('/lua/{luaScript}', [LuaScriptController::class, 'show'])->name('lua.show');
Route::get('/lua/{luaScript}/download', [LuaScriptController::class, 'download'])->name('lua.download');

// News / Blog
Route::get('/news', [PostController::class, 'index'])->name('posts.index');
Route::get('/news/{post}', [PostController::class, 'show'])->name('posts.show');

// Custom Pages
Route::get('/page/{page}', [PageController::class, 'show'])->name('pages.show');

// Statistics
Route::get('/statistics', [StatisticsController::class, 'index'])->name('statistics');

// Sitemap
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap')->withoutMiddleware(['web']);
Route::get('/sitemaps/{part}.xml', [SitemapController::class, 'part'])->where('part', '[a-z]+(-\d+)?')->name('sitemap.part')->withoutMiddleware(['web']);
// Nachweis für IndexNow, nur mit INDEXNOW_KEY
Route::get('/indexnow.txt', function () {
    $key = \App\Console\Commands\SeoIndexNow::key();
    abort_if($key === null, 404);

    return response($key, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
})->name('indexnow.key')->withoutMiddleware(['web']);

// Contact
Route::get('/contact', [ContactController::class, 'show'])->name('contact');
Route::post('/contact', [ContactController::class, 'send'])->name('contact.send');

// User Profiles (public)
Route::get('/user/{user}', [ProfileController::class, 'show'])->name('profile.show');

// Listen mit Dateien, die jemand geteilt hat; die Adresse ist der Schlüssel
Route::where(['token' => '[a-z0-9]{32}'])->prefix('lists/{token}')->name('lists.')->group(function () {
    Route::get('/', [FileListController::class, 'show'])->name('show');
    Route::get('/maps', [FileListController::class, 'sharedMaps'])->middleware('throttle:30,1,file-list-maps')->name('maps');
    Route::get('/login', [FileListController::class, 'login'])->middleware('auth')->name('login');
    Route::post('/copy', [FileListController::class, 'copy'])->middleware(['auth', 'throttle:20,1,file-lists-new'])->name('copy');
    Route::post('/hide', [FileListController::class, 'hide'])->middleware(['auth', 'throttle:30,1,file-lists-hide'])->name('hide');
});

// Abzeichen (public)
Route::get('/achievements', [\App\Http\Controllers\Frontend\AchievementController::class, 'index'])->name('achievements.index');

// RSS Feed
Route::get('/rss/files', [RssFeedController::class, 'files'])->name('rss.files');

// Easter Egg
Route::post('/easter-egg/complete', [EasterEggController::class, 'complete'])
    ->middleware('auth')
    ->name('easter-egg.complete');

// Discord OAuth
Route::get('/auth/discord', [DiscordController::class, 'redirect'])->name('auth.discord.redirect');
Route::get('/auth/discord/callback', [DiscordController::class, 'callback'])->name('auth.discord.callback');

// Auth-required routes
Route::middleware('auth')->group(function () {
    Route::get('settings/privacy/download-export', [\App\Http\Controllers\PrivacyExportController::class, 'download'])->name('settings.privacy.download');
    Route::get('settings/privacy', \App\Livewire\Settings\Privacy::class)->name('settings.privacy');
    // Upload
    Route::get('/upload', [FileController::class, 'upload'])->name('files.upload');
    Route::post('/upload', [FileController::class, 'store'])->name('files.store');
    Route::get('/upload/similar', [FileController::class, 'similar'])->middleware('throttle:60,1')->name('files.similar');
    // Schritt 2: Readme aus dem Archiv auswählen (auch später über die Dateiseite)
    Route::get('/files/{file}/readme', [\App\Http\Controllers\Frontend\FileReadmeController::class, 'edit'])->name('files.readme.edit');
    Route::put('/files/{file}/readme', [\App\Http\Controllers\Frontend\FileReadmeController::class, 'update'])->name('files.readme.update');

    // Notifications
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::match(['get', 'post'], '/notifications/{id}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllRead'])->name('notifications.markAllRead');

// Criteria Rating
Route::post('/files/{file}/rate-criterion', function (\Illuminate\Http\Request $request, \App\Models\File $file) {
    $request->validate(['criteria_id' => 'required|exists:rating_criteria,id', 'score' => 'required|integer|min:1|max:5']);
    \Illuminate\Support\Facades\DB::table('file_criteria_ratings')->updateOrInsert(
        ['file_id' => $file->id, 'rating_criteria_id' => $request->criteria_id, 'user_id' => auth()->id()],
        ['score' => $request->score, 'updated_at' => now(), 'created_at' => now()]
    );
    return response()->json(['ok' => true]);
})->name('files.rateCriterion');

    // File interactions
    Route::post('/files/{file}/rate', [FileController::class, 'rate'])->name('files.rate');
    Route::post('/files/{file}/favorite', [FileController::class, 'favorite'])->name('files.favorite');

    // Comments
    Route::post('/comments', [CommentController::class, 'store'])->name('comments.store');
    Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');
    Route::post('/react/{type}/{id}', [\App\Http\Controllers\ReactionController::class, 'toggle'])
        ->whereIn('type', array_keys(\App\Models\Reaction::REACTABLES))->where('id', '[0-9]{1,18}')
        ->middleware('throttle:60,1')->name('reactions.toggle');

    // Reports
    Route::post('/reports', [ReportController::class, 'store'])->name('reports.store');

    Route::post('/polls/{poll}/vote', [\App\Http\Controllers\Frontend\PollController::class, 'vote'])->name('polls.vote');
    // Profile
    Route::get('/my/favorites', [ProfileController::class, 'favorites'])->name('profile.favorites');
    Route::where(array_fill_keys(['list', 'file', 'item'], '[0-9]{1,18}'))->prefix('my/lists')->name('lists.')->group(function () {
        Route::post('/', [FileListController::class, 'store'])->middleware('throttle:20,1,file-lists-new')->name('store');
        Route::get('/{list}', [FileListController::class, 'edit'])->name('edit');
        Route::get('/{list}/maps', [FileListController::class, 'ownMaps'])->middleware('throttle:30,1,file-list-maps')->name('own-maps');
        Route::middleware('throttle:240,1,file-lists')->group(function () {
            Route::get('/file/{file}', [FileListController::class, 'menu'])->name('menu');
            Route::put('/{list}', [FileListController::class, 'update'])->name('update');
            Route::delete('/{list}', [FileListController::class, 'destroy'])->name('destroy');
            Route::put('/{list}/order', [FileListController::class, 'order'])->name('order');
            Route::put('/{list}/files/{file}', [FileListController::class, 'addFile'])->name('files.add');
            Route::delete('/{list}/files/{file}', [FileListController::class, 'removeFile'])->name('files.remove');
            Route::patch('/{list}/items/{item}', [FileListController::class, 'updateItem'])->name('items.update');
            Route::delete('/{list}/items/{item}', [FileListController::class, 'removeItem'])->name('items.remove');
            Route::post('/{list}/items/{item}/restore', [FileListController::class, 'restoreItem'])->name('items.restore');
            Route::post('/{list}/items/{item}/move', [FileListController::class, 'moveItem'])->name('items.move');
            Route::post('/{list}/items/{item}/newest', [FileListController::class, 'newestItem'])->name('items.newest');
        });
    });
    Route::get('/my/uploads', [ProfileController::class, 'myUploads'])->name('profile.uploads');
    Route::get('/my/settings', [ProfileController::class, 'settings'])->name('profile.settings');
    Route::put('/my/settings', [ProfileController::class, 'updateSettings'])->name('profile.settings.update');
    Route::post('/my/settings/avatar', [ProfileController::class, 'updateAvatar'])->name('profile.avatar.update');
    Route::delete('/my/settings/avatar', [ProfileController::class, 'deleteAvatar'])->name('profile.avatar.delete');
    Route::delete('/my/settings', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::post('/my/settings/delete-account', [ProfileController::class, 'destroy'])->name('profile.destroy.post');
    Route::post('/my/settings/notifications', [ProfileController::class, 'updateNotifications'])->name('profile.notifications.update');
    Route::post('/my/settings/staff-dm', [\App\Http\Controllers\Frontend\StaffDmController::class, 'update'])->name('profile.staff-dm.update');
    Route::post('/my/settings/staff-dm/test', [\App\Http\Controllers\Frontend\StaffDmController::class, 'test'])->middleware('throttle:5,1,staff-dm-test')->name('profile.staff-dm.test');

    // Discord connect/disconnect
    Route::get('/auth/discord/disconnect', [DiscordController::class, 'disconnect'])->name('auth.discord.disconnect');
});

// ===== Clan Fast Download Portal =====
Route::middleware("auth")->prefix("my-fastdl")->group(function () {
    Route::get("/", [ClanFastDlController::class, "index"])->name("clan.fastdl");
    Route::post("/create", [ClanFastDlController::class, "store"])->name("clan.fastdl.store");
    Route::post("/directories", [ClanFastDlController::class, "updateDirectories"])->name("clan.fastdl.directories");
    Route::post("/upload", [ClanFastDlController::class, "upload"])->name("clan.fastdl.upload");
    Route::delete("/file/{file}", [ClanFastDlController::class, "deleteFile"])->name("clan.fastdl.delete");
    // Fallback: verhindert 405 bei direkter GET-Navigation auf die Delete-URL
    Route::get("/file/{file}", fn () => redirect()->route("clan.fastdl"));
});

// ===== Fast Download =====
// These routes respond on dl.wolffiles.eu subdomain
Route::domain('dl.wolffiles.eu')->group(function () {
    Route::get('/', [FastDlController::class, 'index'])->name('fastdl.index');
    Route::get('/{game}', [FastDlController::class, 'listGame'])->name('fastdl.game');
    Route::get('/{game}/{directory}', [FastDlController::class, 'listDirectory'])->name('fastdl.directory');
    Route::get('/{game}/{directory}/{filename}', [FastDlController::class, 'serve'])->name('fastdl.serve');
});

// ===== Donations =====
Route::get("/donate", [DonationController::class, "index"])->name("donate");
Route::post("/donate/paypal-ipn", [DonationController::class, "paypalIpn"])->name("donate.paypal.ipn");

// ===== Tracker =====
Route::get('/tracker', [TrackerController::class, 'index'])->name('tracker.index');
Route::get('/servers', [TrackerController::class, 'servers'])->name('tracker.servers');
Route::get('/servers/export', [TrackerController::class, 'exportServers'])->name('tracker.servers.export');
Route::get('/servers/{server}', [TrackerController::class, 'serverShow'])->name('tracker.server.show');
Route::get('/servers/{server}/export', [TrackerController::class, 'serverExport'])->middleware('throttle:3,1')->name('tracker.server.export');
Route::get('/players', [TrackerController::class, 'players'])->name('tracker.players');
Route::get('/players/{player}', [TrackerController::class, 'playerShow'])->name('tracker.player.show');

// === PLAYER SERVERS (Commit 2) ===
Route::get('/players/{player}/servers', [TrackerController::class, 'playerServers'])->name('tracker.player.servers');

// === PLAYER PROFILE MANAGEMENT (claimed players only) ===
Route::middleware('auth')->group(function () {
    Route::get('/players/{player}/manage', [\App\Http\Controllers\Frontend\PlayerManageController::class, 'index'])->name('tracker.player.manage');
    Route::put('/players/{player}/profile', [\App\Http\Controllers\Frontend\PlayerManageController::class, 'updateProfile'])->name('tracker.player.manage.profile');

    // Player Screenshots
    Route::post('/players/{player}/screenshots', [\App\Http\Controllers\Frontend\PlayerScreenshotController::class, 'upload'])->name('tracker.player.screenshot.upload');
    Route::get('/players/{player}/report', [\App\Http\Controllers\Frontend\TrackerPlayerReportController::class, 'create'])->name('tracker.player.report.create');
    Route::post('/players/{player}/report', [\App\Http\Controllers\Frontend\TrackerPlayerReportController::class, 'store'])->name('tracker.player.report.store');
    Route::put('/players/{player}/screenshots/{screenshot}', [\App\Http\Controllers\Frontend\PlayerScreenshotController::class, 'update'])->name('tracker.player.screenshot.update');
    Route::delete('/players/{player}/screenshots/{screenshot}', [\App\Http\Controllers\Frontend\PlayerScreenshotController::class, 'destroy'])->name('tracker.player.screenshot.destroy');
    Route::post('/players/{player}/screenshots/reorder', [\App\Http\Controllers\Frontend\PlayerScreenshotController::class, 'reorder'])->name('tracker.player.screenshot.reorder');
});

Route::post('/servers/{server}/force-poll', [TrackerController::class, 'forcePoll'])->middleware(['auth', 'throttle:5,1'])->name('tracker.server.force_poll');

// Auth routes (Laravel Breeze)
require __DIR__ . '/auth.php';
// BSP file proxy for 3D map viewer (avoids CORS issues with S3)
// 3D-Viewer-Dateien (BSP, Texturen, Shader-Liste) ohne Session/Cookies ausliefern:
// Antworten mit Set-Cookie cached Cloudflare nie – sonst ging jede Textur jedes Besuchers
// bis S3 durch (hunderte Anfragen pro Map). Zählen auch nicht als "Online-Besucher".
if (! defined('VIEWER_STATELESS')) {
    define('VIEWER_STATELESS', [
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
        \App\Http\Middleware\TrackUserActivity::class,
        \App\Http\Middleware\SetLocale::class,
    ]);
}

Route::get('/bsp-proxy/{file_id}', function (int $file_id) {
    $file = App\Models\File::findOrFail($file_id);
    if (empty($file->bsp_path)) {
        abort(404);
    }

    $s3 = Storage::disk('s3');
    if (!$s3->exists($file->bsp_path)) {
        abort(404);
    }

    return response()->stream(function () use ($s3, $file) {
        echo $s3->get($file->bsp_path);
    }, 200, [
        // Ordner der Lichtkarten (maps/<Name>/lm_0000.tga), in der .bsp selbst steht der Name nicht
        'X-Map-Name' => rawurlencode(App\Services\MapAssetIndex::lightmapFolder($file_id, pathinfo($file->bsp_path, PATHINFO_FILENAME)) ?? ''),
        'Content-Type' => 'application/octet-stream',
        'Content-Disposition' => 'inline',
        'Cache-Control' => 'public, max-age=86400',
    ]);
})->where('file_id', '[0-9]{1,18}')->name('bsp.proxy')->withoutMiddleware(VIEWER_STATELESS);

// Texture proxy for 3D map viewer (S3 -> game-pool -> placeholder)
Route::get('/tex-proxy/{file_id}/{path}', App\Http\Controllers\TexProxyController::class)
    ->where(['file_id' => '[0-9]{1,18}', 'path' => '.*'])->name('tex.proxy')
    ->withoutMiddleware(VIEWER_STATELESS);

// Shader-Liste einer Map (Autoloader fuer den 3D-Viewer)
Route::get('/bsp-shaders/{file_id}', function (int $file_id) {
    try {
        $urls = \Illuminate\Support\Facades\Cache::remember("bsp-shader-list:{$file_id}", 3600, function () use ($file_id) {
            $out = [];
            foreach (\Illuminate\Support\Facades\Storage::disk('s3')->files("bsp/{$file_id}/assets/scripts") as $f) {
                if (\Illuminate\Support\Str::endsWith(strtolower($f), '.shader')) {
                    $out[] = '/tex-proxy/'.$file_id.'/'.substr($f, strlen("bsp/{$file_id}/assets/"));
                }
            }

            return $out;
        });
    } catch (\Throwable) {
        $urls = []; // Speicher nicht erreichbar: nicht merken, der nächste Aufruf versucht es wieder
    }

    return response()->json($urls);
})->where('file_id', '[0-9]{1,18}')->name('bsp.shaders')->withoutMiddleware(VIEWER_STATELESS);
// Public API Documentation
Route::get('/api-docs', function () {
    return view('frontend.api-docs');
})->name('api-docs');

// ==========================================
// Server Hosting
// ==========================================
Route::prefix('hosting')->name('hosting.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Frontend\HostingController::class, 'index'])->name('index');
    Route::get('/configure/{product:slug}', [\App\Http\Controllers\Frontend\HostingController::class, 'configure'])->name('configure');
    Route::post('/calculate-price', [\App\Http\Controllers\Frontend\HostingController::class, 'calculatePrice'])->name('calculate-price');

    Route::middleware('auth')->group(function () {
    Route::get('settings/privacy/download-export', [\App\Http\Controllers\PrivacyExportController::class, 'download'])->name('settings.privacy.download');
    Route::get('settings/privacy', \App\Livewire\Settings\Privacy::class)->name('settings.privacy');
        Route::post('/checkout', [\App\Http\Controllers\Frontend\HostingController::class, 'checkout'])->name('checkout');
        Route::get('/payment/{order}', [\App\Http\Controllers\Frontend\HostingController::class, 'payment'])->name('payment');
        Route::get('/payment/{order}/success', [\App\Http\Controllers\Frontend\HostingController::class, 'paymentSuccess'])->name('payment.success');
        Route::get('/dashboard', [\App\Http\Controllers\Frontend\HostingController::class, 'dashboard'])->name('dashboard');
        Route::get('/server/{order}', [\App\Http\Controllers\Frontend\HostingController::class, 'serverDetail'])->name('server');
        Route::post('/server/{order}/action', [\App\Http\Controllers\Frontend\HostingController::class, 'serverAction'])->name('server.action');
        Route::post('/server/{order}/command', [\App\Http\Controllers\Frontend\HostingController::class, 'sendCommand'])->name('server.command');
        Route::get('/server/{order}/renew', [\App\Http\Controllers\Frontend\HostingController::class, 'renew'])->name('renew');
    });
});

// PayPal IPN for Hosting (no CSRF)
Route::post('/hosting/paypal/ipn', [\App\Http\Controllers\Frontend\HostingController::class, 'paypalIpn'])
    ->name('hosting.paypal.ipn')
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class]);

// Credits
Route::get('/credits', [\App\Http\Controllers\Frontend\CreditsController::class, 'index'])->name('credits');

// ===== Tracker Extended =====
use App\Http\Controllers\Frontend\TrackerExtendedController;

Route::get('/tracker/map', [TrackerExtendedController::class, 'worldMap'])->name('tracker.map');
Route::get('/tracker/rankings', [TrackerExtendedController::class, 'rankings'])->name('tracker.rankings');
Route::get('/tracker/rankings/servers', [TrackerExtendedController::class, 'serverRankings'])->name('tracker.rankings.servers');

// Global Weapon Mastery Leaderboards
Route::get('/tracker/weapons', [\App\Http\Controllers\Frontend\WeaponLeaderboardController::class, 'index'])
    ->name('tracker.weapons.index');
Route::get('/tracker/weapons/{slug}', [\App\Http\Controllers\Frontend\WeaponLeaderboardController::class, 'show'])
    ->name('tracker.weapons.show');
Route::get('/tracker/rankings/players', [TrackerExtendedController::class, 'playerRankings'])->name('tracker.rankings.players');
Route::get('/tracker/clans', [TrackerExtendedController::class, 'clans'])->name('tracker.clans');
Route::get('/clans/recruiting', [TrackerExtendedController::class, 'recruiting'])->name('clans.recruiting');
Route::middleware('auth')->group(function () {
    Route::get('/clans/propose', [TrackerExtendedController::class, 'proposeClanForm'])->name('clans.propose');
    Route::post('/clans/propose', [TrackerExtendedController::class, 'storeProposal'])->middleware('throttle:3,60')->name('clans.propose.store');
});
// Legacy: /tracker/clans/{id} → permanent redirect to /clan/{id}
Route::get('/tracker/clans/{trackerClanId}', function($trackerClanId) {
    return redirect('/clan/' . (int) $trackerClanId, 301);
})->where('trackerClanId', '[0-9]+')->name('tracker.clan.show');

// Public clan page — numeric (tracker_clan_id) or string (owner slug)
Route::get('/clan/{identifier}', [TrackerExtendedController::class, 'clanShowByIdentifier'])
    ->where('identifier', '[A-Za-z0-9_-]+')
    ->name('clan.show');
Route::get('/tracker/compare', [TrackerExtendedController::class, 'playerCompare'])->name('tracker.compare');

// === MATCH BROWSER (Commit 1) ===
Route::get('/tracker/matches', [\App\Http\Controllers\Frontend\TrackerExtendedController::class, 'matchesBrowse'])->name('tracker.matches.browse');
Route::get('/tracker/matches/{match}', [\App\Http\Controllers\Frontend\TrackerExtendedController::class, 'matchShow'])->name('tracker.matches.show');

Route::get('/tracker/scrims', [TrackerExtendedController::class, 'scrims'])->name('tracker.scrims');

Route::middleware('auth')->group(function () {
    Route::get('settings/privacy/download-export', [\App\Http\Controllers\PrivacyExportController::class, 'download'])->name('settings.privacy.download');
    Route::get('settings/privacy', \App\Livewire\Settings\Privacy::class)->name('settings.privacy');
    Route::get('/tracker/scrims/create', [TrackerExtendedController::class, 'scrimCreate'])->name('tracker.scrims.create');
    Route::post('/tracker/scrims', [TrackerExtendedController::class, 'scrimStore'])->name('tracker.scrims.store');
    Route::post('/servers/{server}/rate', [TrackerExtendedController::class, 'rateServer'])->name('tracker.server.rate');
});

// ===== Tracker Claims =====
use App\Http\Controllers\Frontend\TrackerClaimController;
use App\Http\Controllers\Frontend\TrackerClaimAdminController;

Route::middleware('auth')->group(function () {
    Route::get('settings/privacy/download-export', [\App\Http\Controllers\PrivacyExportController::class, 'download'])->name('settings.privacy.download');
    Route::get('settings/privacy', \App\Livewire\Settings\Privacy::class)->name('settings.privacy');
    // Player claims
    Route::get('/tracker/players/{player}/claim', [TrackerClaimController::class, 'claimPlayer'])->name('tracker.claim.player');
    Route::post('/tracker/players/{player}/claim', [TrackerClaimController::class, 'storePlayerClaim'])->name('tracker.claim.player.store');

    // Clan claims
    Route::get('/tracker/clans/{clan}/claim', [TrackerClaimController::class, 'claimClan'])->name('tracker.claim.clan');
    Route::post('/tracker/clans/{clan}/claim', [TrackerClaimController::class, 'storeClanClaim'])->name('tracker.claim.clan.store');

// --- Clan Pages (Phase 4) ---
// clan = slug (registered Clan). Management gated im Controller via ClanManager-Rolle.
Route::middleware('auth')->group(function () {
    // Bewerbung absenden (jeder eingeloggte User)

    Route::post('/clan/{managedClan}/apply', function (\Illuminate\Http\Request $request, \App\Models\Clan $managedClan) {
        $data = $request->validate([
            'player_name' => 'required|string|max:255',
            'contact'     => 'nullable|string|max:255',
            'message'     => 'required|string|min:5|max:2000',
        ]);
        \App\Models\ClanApplication::create(array_merge($data, [
            'clan_id'           => $managedClan->id,
            'applicant_user_id' => auth()->id(),
            'status'            => \App\Models\ClanApplication::STATUS_PENDING,
        ]));
        return back()->with('success', __('site.your_application_has_been_submitted'));
    })->name('clan.apply');

    // Management-Dashboard
    // Bind {clan} param in this group to Clan resolved by tracker_clan_id




                Route::get('/clan/{managedClan}/manage', [\App\Http\Controllers\Frontend\ClanManageController::class, 'index'])->name('clan.manage');
    Route::put('/clan/{managedClan}/content', [\App\Http\Controllers\Frontend\ClanManageController::class, 'updateContent'])->name('clan.manage.content');
    Route::put('/clan/{managedClan}/members/{member}', [\App\Http\Controllers\Frontend\ClanManageController::class, 'updateMember'])->name('clan.manage.member');
    Route::post('/clan/{managedClan}/squads', [\App\Http\Controllers\Frontend\ClanManageController::class, 'storeSquad'])->name('clan.manage.squad.store');
    Route::delete('/clan/{managedClan}/squads/{squad}', [\App\Http\Controllers\Frontend\ClanManageController::class, 'deleteSquad'])->name('clan.manage.squad.delete');
    Route::post('/clan/{managedClan}/managers', [\App\Http\Controllers\Frontend\ClanManageController::class, 'storeManager'])->name('clan.manage.manager.store');
    Route::put('/clan/{managedClan}/managers/{manager}', [\App\Http\Controllers\Frontend\ClanManageController::class, 'updateManager'])->name('clan.manage.manager.update');
    Route::delete('/clan/{managedClan}/managers/{manager}', [\App\Http\Controllers\Frontend\ClanManageController::class, 'deleteManager'])->name('clan.manage.manager.delete');
    Route::post('/clan/{managedClan}/managers/{manager}/transfer-ownership', [\App\Http\Controllers\Frontend\ClanManageController::class, 'transferOwnership'])->name('clan.manage.manager.transfer');
    Route::post('/clan/{managedClan}/news', [\App\Http\Controllers\Frontend\ClanManageController::class, 'storeNews'])->name('clan.manage.news.store');
    Route::delete('/clan/{managedClan}/news/{post}', [\App\Http\Controllers\Frontend\ClanManageController::class, 'deleteNews'])->name('clan.manage.news.delete');
    Route::put('/clan/{managedClan}/applications/{application}', [\App\Http\Controllers\Frontend\ClanManageController::class, 'reviewApplication'])->name('clan.manage.app.review');
    Route::post('/clan/{managedClan}/api-key/request', [\App\Http\Controllers\Frontend\ClanManageController::class, 'requestApiKey'])->name('clan.manage.api-key.request');
    Route::get('/clan/{managedClan}/members/search', [\App\Http\Controllers\Frontend\ClanManageController::class, 'searchPlayers'])->name('clan.manage.member.search');
    Route::post('/clan/{managedClan}/members', [\App\Http\Controllers\Frontend\ClanManageController::class, 'addMember'])->name('clan.manage.member.add');
    Route::delete('/clan/{managedClan}/members/{member}', [\App\Http\Controllers\Frontend\ClanManageController::class, 'removeMember'])->name('clan.manage.member.remove');
    Route::post('/clan/{managedClan}/auto-join', [\App\Http\Controllers\Frontend\ClanManageController::class, 'updateAutoJoin'])->name('clan.manage.auto_join');

    // Member block-list
    Route::post('/clan/{managedClan}/members/{member}/block', [\App\Http\Controllers\Frontend\ClanManageController::class, 'blockMember'])->name('clan.manage.member.block');
    Route::post('/clan/{managedClan}/blocks', [\App\Http\Controllers\Frontend\ClanManageController::class, 'addBlock'])->name('clan.manage.block.add');
    Route::delete('/clan/{managedClan}/blocks/{block}', [\App\Http\Controllers\Frontend\ClanManageController::class, 'removeBlock'])->name('clan.manage.block.remove');

    // Member block-list
    Route::post('/clan/{managedClan}/servers/{server}/toggle', [\App\Http\Controllers\Frontend\ClanManageController::class, 'toggleServerVisibility'])->name('clan.manage.server.toggle');

    // Server Manage Dashboard (claimed servers)
    Route::get('/servers/{server}/manage', [\App\Http\Controllers\Frontend\ServerManageController::class, 'index'])->name('server.manage');
    Route::put('/servers/{server}/manage/content', [\App\Http\Controllers\Frontend\ServerManageController::class, 'updateContent'])->name('server.manage.content');
    Route::post('/servers/{server}/manage/link-clan', [\App\Http\Controllers\Frontend\ServerManageController::class, 'linkClan'])->name('server.manage.link-clan');
    Route::post('/servers/{server}/manage/unlink-clan', [\App\Http\Controllers\Frontend\ServerManageController::class, 'unlinkClan'])->name('server.manage.unlink-clan');
});

    // My claims
    Route::get('/tracker/my-claims', [TrackerClaimController::class, 'myClaims'])->name('tracker.my-claims');
});

// Ansprüche prüfen: nur mit demselben Recht wie im Admin-Bereich
Route::middleware(['auth', 'can:update_tracker::claim'])->prefix('tracker/admin')->group(function () {
    Route::get('/claims', [TrackerClaimAdminController::class, 'index'])->name('tracker.admin.claims');
    Route::get('/claims/{claim}', [TrackerClaimAdminController::class, 'show'])->name('tracker.admin.claims.show');
    Route::post('/claims/{claim}/approve', [TrackerClaimAdminController::class, 'approve'])->name('tracker.admin.claims.approve');
    Route::post('/claims/{claim}/reject', [TrackerClaimAdminController::class, 'reject'])->name('tracker.admin.claims.reject');
});

// ===== Tracker Server Claims =====
Route::middleware('auth')->group(function () {
    Route::get('settings/privacy/download-export', [\App\Http\Controllers\PrivacyExportController::class, 'download'])->name('settings.privacy.download');
    Route::get('settings/privacy', \App\Livewire\Settings\Privacy::class)->name('settings.privacy');
    Route::get('/tracker/servers/{server}/claim', [\App\Http\Controllers\Frontend\TrackerClaimController::class, 'claimServer'])->name('tracker.claim.server');
    Route::post('/tracker/servers/{server}/claim', [\App\Http\Controllers\Frontend\TrackerClaimController::class, 'storeServerClaim'])->name('tracker.claim.server.store');
});

// Server live data API
Route::get('/tracker/servers/{server}/live', [\App\Http\Controllers\Frontend\TrackerController::class, 'serverLiveData'])->name('tracker.server.live');
require __DIR__.'/ettv-routes.php';

// =====================
// FORUM
// =====================
use App\Http\Controllers\ForumController;

Route::prefix('forum')->name('forum.')->group(function () {
    // Öffentlich
    Route::get('/', [ForumController::class, 'index'])->name('index');
    Route::get('/{category}', [ForumController::class, 'category'])->name('category');
    Route::get('/{category}/{thread}', [ForumController::class, 'thread'])->name('thread');

    // Eingeloggte User
    Route::middleware('auth')->group(function () {
    Route::get('settings/privacy/download-export', [\App\Http\Controllers\PrivacyExportController::class, 'download'])->name('settings.privacy.download');
    Route::get('settings/privacy', \App\Livewire\Settings\Privacy::class)->name('settings.privacy');
        Route::get('/{category}/new-thread/create', [ForumController::class, 'createThread'])->name('create-thread');
        Route::post('/{category}/new-thread/create', [ForumController::class, 'storeThread'])->name('store-thread');
        Route::post('/{category}/{thread}/reply', [ForumController::class, 'storePost'])->name('store-post');
        Route::get('/post/{post}/edit', [ForumController::class, 'editPost'])->name('edit-post');
        Route::put('/post/{post}', [ForumController::class, 'updatePost'])->name('update-post');
        Route::delete('/post/{post}', [ForumController::class, 'deletePost'])->name('delete-post');

        // Moderation (Admin + Moderator)
        Route::post('/thread/{thread}/toggle-pin', [ForumController::class, 'togglePin'])->name('toggle-pin');
        Route::post('/thread/{thread}/toggle-lock', [ForumController::class, 'toggleLock'])->name('toggle-lock');
        Route::post('/thread/{thread}/move', [ForumController::class, 'moveThread'])->name('move-thread');
        Route::delete('/thread/{thread}/delete', [ForumController::class, 'deleteThread'])->name('delete-thread');
    });
});

// Legacy Tracker API redirects — forward old URLs to /api/v1/tracker/
Route::get('/api/tracker/{any}', function ($any) {
    return redirect('/api/v1/tracker/' . $any . (request()->getQueryString() ? '?' . request()->getQueryString() : ''), 301);
})->where('any', '.*');

// Tracker banners (PNG signatures for forums/Discord)
Route::get('/tracker/server/{server}/banner.png', [\App\Http\Controllers\Tracker\BannerController::class, 'server'])
    ->name('tracker.server.banner');

Route::get('/tracker/player/{player}/banner.png', [\App\Http\Controllers\Tracker\BannerController::class, 'player'])
    ->name('tracker.player.banner');

// Vertical HTML embed banner (iframe)
Route::get('/tracker/server/{server}/embed', [\App\Http\Controllers\Tracker\BannerController::class, 'serverEmbed'])
    ->name('tracker.server.embed');
Route::get('/tracker/player/{player}/embed', [\App\Http\Controllers\Tracker\BannerController::class, 'playerEmbed'])
    ->name('tracker.player.embed');

// ============================================================
// Multipart Upload API (for Uppy.io browser-direct uploads to S3)
// ============================================================
Route::middleware('auth')->prefix('upload-api')->name('upload.')->group(function () {
    Route::post('/init',     [\App\Http\Controllers\MultipartUploadController::class, 'init'])->name('init');
    Route::post('/sign',     [\App\Http\Controllers\MultipartUploadController::class, 'sign'])->name('sign');
    Route::post('/complete', [\App\Http\Controllers\MultipartUploadController::class, 'complete'])->name('complete');
    Route::post('/abort',    [\App\Http\Controllers\MultipartUploadController::class, 'abort'])->name('abort');
});

// =====================================================================
// Direct Messages (PM System) -- Phase 4
// =====================================================================
Route::middleware("auth")->prefix("dm")->name("dm.")->group(function () {
    Route::get("/",                        [DmController::class, "inbox"])->name("inbox");
    Route::get("/compose",                 [DmController::class, "compose"])->name("compose");
    Route::post("/",                       [DmController::class, "store"])->name("store");
    Route::get("/settings",                [DmController::class, "settings"])->name("settings");
    Route::post("/settings",               [DmController::class, "updateSettings"])->name("settings.update");
    Route::post("/blocks",                 [DmController::class, "blockUser"])->name("blocks.store");
    Route::delete("/blocks/{block}",       [DmController::class, "unblockUser"])->name("blocks.destroy")->whereNumber("block");
    Route::get("/{conversation}",          [DmController::class, "show"])->name("show")->whereNumber("conversation");
    Route::post("/{conversation}/reply",   [DmController::class, "reply"])->name("reply")->whereNumber("conversation");
    Route::get("/files/{attachment}",         [PmAttachmentController::class, "download"])->name("files.download")->whereNumber("attachment");
    Route::get("/files/{attachment}/preview", [PmAttachmentController::class, "preview"])->name("files.preview")->whereNumber("attachment");
    Route::delete("/{conversation}",       [DmController::class, "softDelete"])->name("delete")->whereNumber("conversation");
});

// Testserver System (public testing) 
require __DIR__ . '/testserver-routes.php';

// -- Wolffiles Uploader: redirect legacy .appinstaller URL to GitHub releases --
// The desktop app (<=1.1.2) hardcodes this URL as the "Download Update" target.
// We keep the URL alive as a 302 to the latest GitHub release so existing
// installations can find their way to new versions.
Route::get('/downloads/wolffiles-uploader.appinstaller', function () {
    return redirect('https://github.com/wolffileseu/wolffiles-uploader/releases/latest', 302);
})->name('uploader.appinstaller.legacy');

// Convenience alias for users / docs / Discord posts.
Route::get('/downloads/wolffiles-uploader', function () {
    return redirect('https://github.com/wolffileseu/wolffiles-uploader/releases/latest', 302);
})->name('uploader.download');


// --- NDA Signatur (oeffentlich, Einmal-Token) ---
Route::get('/nda/{token}', [\App\Http\Controllers\NdaSigningController::class, 'show'])
    ->middleware('throttle:20,1')
    ->where('token', '[A-Za-z0-9]{1,128}')
    ->name('nda.show');

Route::post('/nda/{token}', [\App\Http\Controllers\NdaSigningController::class, 'store'])
    ->middleware('throttle:10,1')
    ->where('token', '[A-Za-z0-9]{1,128}')
    ->name('nda.store');
