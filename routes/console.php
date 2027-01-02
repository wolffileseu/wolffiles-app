<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Zuerst, weil jemand darauf wartet: Was unten ohne runInBackground läuft, hält alles danach auf.
// Neue Uploads prüfen (nicht in der Warteschlange: clamscan braucht mehr Speicher, als die Arbeitsprozesse dürfen)
Schedule::command('wolffiles:virus-scan --new --budget=20')->everyMinute()->when(fn () => config('services.clamav.enabled'))->runInBackground()->withoutOverlapping(60);
Schedule::command('pm:scan-attachments --new')->everyMinute()->runInBackground()->withoutOverlapping(60);

// Trending alle 2 Stunden aktualisieren
Schedule::command('wolffiles:trending')->everyTwoHours();

// Abzeichen: sofort prüft CheckUserBadges, nachts kommt dazu, was ohne eigene Aktion wächst (Downloads, Jahre)
Schedule::command('wolffiles:achievements')->daily()->withoutOverlapping(60);

// Map of the Week
Schedule::command('wolffiles:map-of-week')->weeklyOn(1, '08:00');

// Clear Temp
Schedule::command('cleanup:temp')->daily();

// Tägliche Sammel-Mail (Profil → Benachrichtigungen: Kommentare/Downloads/Bewertungen „1× pro Tag“)
Schedule::command('notifications:daily-digest')->dailyAt('08:00')->withoutOverlapping();

// ===== Tracker =====
// Discover new servers from master servers
Schedule::command('tracker:discover-servers')->everyFifteenMinutes()->withoutOverlapping();

// Poll all active servers
Schedule::command('tracker:poll-servers')->everyThirtySeconds()->withoutOverlapping();

// Cleanup ghost/spam servers daily
Schedule::command('tracker:health-check')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('tracker:cleanup-servers --days-never-online=1')->dailyAt('03:00');
Schedule::command('tracker:cleanup-sessions')->everyTenMinutes()->withoutOverlapping();
Schedule::command('tracker:cleanup-matches')->hourly()->withoutOverlapping();
Schedule::command('tracker:calculate-elo')->dailyAt('02:30')->withoutOverlapping();

// Rankings: daily/weekly/monthly/alltime — runs after ELO is calculated
Schedule::command('tracker:calculate-rankings --period=daily')->dailyAt('02:45')->withoutOverlapping();
Schedule::command('tracker:calculate-rankings --period=weekly')->weeklyOn(1, '03:00')->withoutOverlapping();
Schedule::command('tracker:calculate-rankings --period=monthly')->monthlyOn(1, '03:15')->withoutOverlapping();
Schedule::command('tracker:calculate-rankings --period=alltime')->dailyAt('03:30')->withoutOverlapping();

// Sync maps with Wolffiles downloads
Schedule::command('tracker:sync-maps')->hourly();

// Fast Download
Schedule::command('fastdl:sync-maps')->hourly();
Schedule::command('fastdl:extract-pk3s --batch=50 --category=Maps')->hourly();


Schedule::command('analytics:fill-geoip --limit=50')->everyFiveMinutes();

// Server Hosting Lifecycle
use Illuminate\Support\Facades\Schedule;

Schedule::command('servers:send-reminders')->dailyAt('09:00');
Schedule::command('servers:suspend-expired')->dailyAt('00:15');
Schedule::command('servers:terminate-old')->dailyAt('01:00');
Schedule::command('servers:sync-status')->hourly();

// Omni-Bot: Änderungen von GitHub holen, liegengebliebene Freigaben noch einmal versuchen
Schedule::command('omnibot:sync --pull')->everySixHours()->withoutOverlapping();

// Rebuild server rankings every 30 minutes (materialized 30d avg_players snapshot);
// die Spieler nur, wenn der Ereignis-Job sie nicht gerade erst gerechnet hat
Schedule::command('tracker:rebuild-rankings-30d --min-age=900')->everyThirtyMinutes()->withoutOverlapping()->runInBackground();

// Top-Spieler je Server: alle 10 Minuten nur Server, auf denen gespielt wurde, nachts alle
Schedule::command('tracker:rebuild-top-players -q')->everyTenMinutes()->withoutOverlapping();
Schedule::command('tracker:rebuild-top-players --all -q')->dailyAt('04:50')->withoutOverlapping();

// Meiste gleichzeitige Spieler je Map (Dateiseiten): laufend neue Sitzungen, nachts alles neu (gleicht gelöschte Sitzungen ab)
Schedule::command('tracker:map-peaks')->everyFiveMinutes()->withoutOverlapping()->runInBackground();
Schedule::command('tracker:map-peaks --all')->dailyAt('05:20')->withoutOverlapping()->runInBackground();

// Hall of Fame / Map-Bestenliste / Waffen-Meta aktiver Server vorberechnen (/servers/{id})
Schedule::command('tracker:warm-server-stats')->everyTenMinutes()->withoutOverlapping()->runInBackground();

// Admin "Analytics": Berichte vorberechnen (site_analytics hat >20 Mio. Zeilen)
Schedule::command('analytics:warm --period=1')->everyTenMinutes()->withoutOverlapping()->runInBackground();
Schedule::command('analytics:warm --period=7')->everyThirtyMinutes()->withoutOverlapping()->runInBackground();
Schedule::command('analytics:warm --period=30')->everyTwoHours(5)->withoutOverlapping()->runInBackground();
Schedule::command('analytics:warm --period=90 --period=all')->cron('15 */6 * * *')->withoutOverlapping()->runInBackground();

// Refresh offline-server text report every 10 min
Schedule::command('tracker:offline-report -q')->everyTenMinutes()->withoutOverlapping();

// === BOT CLEANUP SAFETY-NET (Commit 6) ===
// Run daily cleanup as safety net in case new bot variants slip past the
// in-handler prevention (other bot software, custom names, etc).
Schedule::command('tracker:cleanup-bots --force')->dailyAt('04:15')->withoutOverlapping();

// =====================================================================
// PM (Direct Messages) retention -- Phase 8
// =====================================================================
// Purge message bodies and attachments older than retention_body_days
// (default 180 days). Conversations with active reports or evidence
// snapshots are skipped.
Schedule::command('pm:purge-retention')->dailyAt('03:45')->withoutOverlapping();
// Anhänge: ausgefallene Virenprüfungen nachholen, verwaiste Dateien löschen
Schedule::command('pm:scan-attachments')->everyTenMinutes()->runInBackground()->withoutOverlapping(60);
Schedule::command('pm:clean-attachments')->dailyAt('03:55')->withoutOverlapping();

// =====================================================================
// Queue maintenance: prune failed_jobs older than 72h
// Prevents the table from growing unbounded after silent job failures
// (see incident 2026-05-23: 1.2M rows, 10.7 GB, full poll outage)
// =====================================================================
Schedule::command('queue:prune-failed --hours=72')->dailyAt('04:30')->withoutOverlapping();

Schedule::command('testserver:rotate-idle')->everyTwoHours()->withoutOverlapping();

// Map-Levelshots fuer Tracker-Maps taeglich extrahieren
\Illuminate\Support\Facades\Schedule::command('banner:extract-levelshots --tracker-only')->dailyAt('05:30');

// Komplett-Archiv (versteckter Link /archive/{token}): täglich um 0:00, nur wenn sich Dateien geändert haben.
// "Jetzt neu bauen" im Admin wird alle 5 Minuten abgeholt.
Schedule::command('archive:build-full')->dailyAt('00:00')->runInBackground()->withoutOverlapping(720);
Schedule::command('archive:build-full --if-requested')->everyFiveMinutes()->runInBackground()->withoutOverlapping(720);

// Map-übergreifender Textur-Index für den 3D-Viewer (neue Uploads werden sofort eingetragen,
// nachts kompletter Abgleich mit S3 + Neuprüfung der fehlenden Texturen).
Schedule::command('assets:build-shared-index')->dailyAt('03:30')->runInBackground()->withoutOverlapping(120);
// Sonntags alle Map-Shader neu einlesen (geänderte/gelöschte Maps)
Schedule::command('assets:build-shared-index --full-shaders --no-recheck')->weeklyOn(0, '05:00')->runInBackground()->withoutOverlapping(240);
// Neue Maps: alle Texturen aus der BSP prüfen (fehlende → missing_textures), danach Pakete + Index
Schedule::command('bsp:scan-textures --only-new')->dailyAt('02:30')->runInBackground()->withoutOverlapping(120);
Schedule::command('assets:import-packs --no-recheck')->dailyAt('03:00')->runInBackground()->withoutOverlapping(120);

// Lokaler Texturcache des 3D-Viewers (TexProxyController::s3Get): alte Einträge entfernen.
Schedule::call(function () {
    $dir = storage_path('app/tex-cache');
    if (! is_dir($dir)) return;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
        if ($f->isFile() && $f->getMTime() < time() - 2 * 86400) @unlink($f->getPathname());
    }
})->dailyAt('04:30')->name('tex-cache-cleanup')->withoutOverlapping();

// Spam-Prüfung neuer Profile (stopforumspam.com), stündlich nur ungeprüfte
Schedule::command('users:spam-check --limit=300')->hourly()->runInBackground()->withoutOverlapping(60);

// Wolffiles Wayback: Websites nach und nach archivieren
foreach (range(0, 2) as $w) {
    Schedule::command("wayback:crawl --budget=55 --workers=3 --worker={$w}")->everyMinute()->runInBackground()->withoutOverlapping(30);
}
Schedule::command('wayback:live --budget=55')->everyMinute()->runInBackground()->withoutOverlapping(15);
// Schadsoftware-Prüfung des Archivs + tägliches Update der Virensignaturen (eigene DB, freshclam-Dienst läuft nicht)
Schedule::command('wayback:find-sites --scan')->dailyAt('05:10')->runInBackground()->withoutOverlapping(60);
// Links, Partner und Banner archivierter Seiten führen zu weiteren vergessenen Websites
Schedule::command('wayback:find-sites --links=1500 --budget=50')->everyFiveMinutes()->runInBackground()->withoutOverlapping(15);
Schedule::command('wayback:find-sites --check=30 --budget=50')->everyTenMinutes()->runInBackground()->withoutOverlapping(15);
// Geprüfte Vorschläge selbst aufnehmen (Zeitgrenze automatisch: Parkseiten, Verkauf, Spam bleiben draußen)
Schedule::command('wayback:find-sites --auto=5 --budget=50')->everyTwoMinutes()->runInBackground()->withoutOverlapping(15);
Schedule::command('wayback:scan --budget=50')->everyFiveMinutes()->runInBackground()->withoutOverlapping(15);
Schedule::command('clamav:update')->dailyAt('04:40')->runInBackground()->withoutOverlapping(60);
// Was noch nicht geprüft ist, nachholen
Schedule::command('wolffiles:virus-scan --budget=50')->hourlyAt(20)->runInBackground()->withoutOverlapping(180);
// Neue Map-Videos des YouTube-Kanals bei den Dateien eintragen (nur mit YOUTUBE_API_KEY)
Schedule::command('youtube:sync')->everyTenMinutes()->when(fn () => filled(config('services.youtube.key')))->runInBackground()->withoutOverlapping(30);
// Größe von Datenbank und Dateispeicher für /statistics (listet den ganzen Speicher, dauert einige Minuten)
Schedule::command('stats:storage')->dailyAt('06:45')->runInBackground()->withoutOverlapping(120);
// Sitemap für Suchmaschinen (fertige Dateien, /sitemap.xml baut nichts mehr selbst)
Schedule::command('sitemap:build')->hourlyAt(35)->runInBackground()->withoutOverlapping(30);
// Abgelaufene Sitzungen löschen (session.lottery ist aus)
Schedule::command('sessions:prune')->dailyAt('04:10')->runInBackground()->withoutOverlapping(60);
