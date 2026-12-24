<?php

namespace App\Http\Controllers;

use App\Models\WaybackPage;
use App\Models\WaybackSite;
use App\Services\Wayback\HtmlRewriter;
use App\Services\Wayback\MalwareScanner;
use App\Services\Wayback\WaybackUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class WaybackController extends Controller
{
    /**
     * Archivierte Seiten: keine CSP-Sandbox, weil alte Framesets Nachbar-Frames navigieren
     * (parent.menuF.location = …), was in einer Sandbox nie erlaubt ist (vom Betreiber freigegeben, 23.12.2026).
     * Schutz: MalwareScanner entfernt Schadcode beim Ausliefern, Session-Cookie ist HttpOnly,
     * Laden/Senden nur zu wayback.wolffiles.eu selbst, Formulare, Plugins und Service Worker gesperrt.
     */
    private const CSP = "default-src 'self' 'unsafe-inline' 'unsafe-eval' data: blob:; worker-src 'none'; object-src 'none'; form-action 'none'; base-uri 'self'";

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $sites = WaybackSite::where('is_public', true)->where('pages_done', '>', 0)->orderBy('domain')->get();

        $results = collect();
        if (mb_strlen($q) >= 2) {
            $results = WaybackPage::query()
                ->whereIn('site_id', $sites->pluck('id'))
                ->where('status', 'done')
                ->where(fn ($w) => $w->where('title', 'like', '%' . $q . '%')->orWhere('path', 'like', '%' . $q . '%'))
                ->orderByRaw("mime like '%html%' desc")
                ->limit(100)
                ->get();
        }

        // Kategorien: Zähler für die Auswahl, ohne Auswahl nach Kategorie gruppiert
        $categories = collect(\App\Services\Wayback\SiteClassifier::CATEGORIES);
        $counts = $sites->countBy(fn ($s) => $s->category ?: 'other');
        $cat = $categories->contains($request->query('cat')) ? $request->query('cat') : null;
        $groups = $categories->mapWithKeys(fn ($c) => [$c => $sites->filter(fn ($s) => ($s->category ?: 'other') === $c)->values()])
            ->filter(fn ($g, $c) => $g->isNotEmpty() && (! $cat || $c === $cat));

        return response()->view('wayback.index', compact('sites', 'q', 'results', 'counts', 'cat', 'groups'));
    }

    public function show(Request $request, string $host, ?string $path = null)
    {
        // Sprache wie auf wolffiles.eu (Cookie gilt für alle Subdomains)
        $langs = array_keys(config('languages', ['en' => []]));
        $cookie = $request->cookie('locale');
        app()->setLocale(in_array($cookie, $langs, true) ? $cookie : ($request->getPreferredLanguage($langs) ?? 'en'));
        $host = WaybackUrl::cleanDomain($host);
        $site = $this->siteFor($host);
        if (! $site) {
            // Eingebettete Datei von einem fremden Server (z.B. Bilder-Hoster)
            $raw = '/' . ($path ?? '') . ($path !== null && str_ends_with($request->getPathInfo(), '/') ? '/' : '');
            $qs = $request->server('QUERY_STRING');
            $page = WaybackPage::where('url_hash', WaybackUrl::hash($host, $raw . ($qs ? '?' . $qs : '')))
                ->where('status', 'done')->whereIn('site_id', $this->publicSites()->pluck('id'))->first();
            // HTML fremder Server nur, wenn es als Frame einer archivierten Seite geholt wurde
            if (! $page) {
                // Schlichte Antwort statt der Wolffiles-Fehlerseite (steckt oft in einem Frame oder ist ein Bild)
                return response('<!DOCTYPE html><meta charset="utf-8"><body style="font:14px Arial,sans-serif;color:#888;padding:12px">'
                    . e(__('wayback.missing', ['path' => $host . $raw])) . '</body>', 404)
                    ->header('Content-Security-Policy', self::CSP)->header('Cache-Control', 'no-cache');
            }

            return $this->serve($page);
        }

        // Laravel schneidet den Schrägstrich am Ende ab – für Verzeichnis-URLs brauchen wir ihn
        $rawPath = '/' . ($path ?? '') . ($path !== null && str_ends_with($request->getPathInfo(), '/') ? '/' : '');
        if ($path === null && ! str_ends_with($request->getPathInfo(), '/')) {
            return redirect()->away(WaybackUrl::to($host, '/'), 301); // relative Links brauchen den Schrägstrich
        }
        $qs = $request->server('QUERY_STRING');
        $full = $rawPath . ($qs !== null && $qs !== '' ? '?' . $qs : '');

        $page = $this->find($site, $host, $full);
        // "datei.php?" ohne Parameter: so gespeichert, das "?" kommt aber beim Server nicht immer an
        if (! $page && ($qs === null || $qs === '')) {
            $page = $this->find($site, $host, $rawPath . '?');
        }
        if (! $page) {
            // Datei dieses Hosts, die als Teil einer anderen archivierten Website geholt wurde
            // (z. B. Logos von wolfmap.de in den Unterseiten hdet/european-style)
            $page = WaybackPage::where('url_hash', WaybackUrl::hash($host, $full))->where('status', 'done')
                ->whereIn('site_id', $this->publicSites()->pluck('id'))->first();
        }

        if (! $page) {
            // Verzeichnis ohne Schrägstrich, Startseiten-Varianten
            foreach ($this->alternatives($rawPath) as $alt) {
                if ($p = $this->find($site, $host, $alt . ($qs ? '?' . $qs : ''))) {
                    return redirect()->away(WaybackUrl::to($host, $alt) . ($qs ? '?' . $qs : ''));
                }
            }

            return response()->view('wayback.missing', [
                'site' => $site, 'host' => $host, 'path' => $full,
                'pages' => $site->pages()->where('status', 'done')->where('mime', 'like', '%html%')->orderBy('path')->limit(300)->get(),
            ], 404)->header('Content-Security-Policy', self::CSP);
        }

        return $this->serve($page);
    }

    private function serve(WaybackPage $page)
    {
        // Datei gibt es auf Wolffiles → unseren Link nutzen
        if ($page->file_id && ($file = \App\Models\File::find($page->file_id)) && $file->status === 'approved') {
            return redirect()->away(rtrim(config('app.url'), '/') . '/files/' . $file->slug);
        }
        // Seite hat damals weitergeleitet → zum Ziel im Archiv (sonst zu archive.org)
        if ($page->redirect_to) {
            [$host, $path] = WaybackUrl::split($page->redirect_to);
            if (in_array($host, $this->hosts(), true)) {
                return redirect()->to(WaybackUrl::to($host, $path), 302)->header('Cache-Control', 'no-cache');
            }

            return redirect()->away($page->site?->source === 'live'
                ? $page->redirect_to
                : 'https://web.archive.org/web/' . $page->timestamp . '/' . $page->redirect_to);
        }
        if (! $page->s3_key || $page->mime === 'redirect') {
            abort(404); // Weiterleitung ohne Ziel nie als Datei ausliefern
        }
        // Virenscanner hat Schadsoftware gefunden → nicht ausliefern
        if ($page->scan_status === 'blocked') {
            return response()->view('wayback.blocked', ['page' => $page], 403)
                ->header('Content-Security-Policy', self::CSP)->header('Cache-Control', 'no-cache');
        }
        $mime = $page->mime ?: 'application/octet-stream';
        $isJs = str_contains($mime, 'javascript') && ($page->size ?? 0) < 5 * 1024 * 1024;
        $rewrite = $page->isHtml() || str_contains($mime, 'css') || $isJs;
        $body = null;
        if ($rewrite) {
            $body = Storage::disk('s3')->get($page->s3_key);
            abort_if($body === null, 404);
            $scanner = new MalwareScanner($this->hosts(), (string) $page->timestamp);
            $rw = new HtmlRewriter($this->hosts());
            if ($page->isHtml()) {
                [$body] = $scanner->cleanHtml($body);
                $body = $rw->html($body, $page);
            } elseif ($isJs) {
                [$body] = $scanner->cleanJs($body);
            } else {
                $body = $rw->css($body, $page->host);
            }
        }

        $headers = [
            'Content-Type' => $mime === 'unk' ? 'application/octet-stream' : $mime,
            'Content-Security-Policy' => self::CSP,
            'X-Content-Type-Options' => 'nosniff',
            // Seiten können sich ändern (neu archiviert) – nur Bilder/Dateien lange cachen
            'Cache-Control' => $page->isHtml() || str_contains($mime, 'css') ? 'no-cache, max-age=0' : 'public, max-age=86400',
            'X-Robots-Tag' => 'noarchive',
        ];
        if (! $page->isHtml() && ! preg_match('#^(image|text)/#', $mime) && ! str_contains($mime, 'javascript')) {
            $headers['Content-Disposition'] = 'attachment; filename="' . addslashes(basename(parse_url($page->path, PHP_URL_PATH) ?: 'download')) . '"';
        }

        if ($body !== null) {
            return response($body, 200, $headers);
        }

        $stream = Storage::disk('s3')->readStream($page->s3_key);
        abort_unless($stream, 404);
        if ($page->size) {
            $headers['Content-Length'] = $page->size;
        }

        return response()->stream(function () use ($stream) {
            fpassthru($stream);
            is_resource($stream) && fclose($stream);
        }, 200, $headers);
    }

    private function find(WaybackSite $site, string $host, string $path): ?WaybackPage
    {
        $page = WaybackPage::where('url_hash', WaybackUrl::hash($host, $path))->where('site_id', $site->id)->first();
        if (! $page && ($clean = WaybackUrl::stripSession($path)) !== $path) {
            // Gespeichert wird ohne Session-ID und mit & statt &amp;
            $page = WaybackPage::where('url_hash', WaybackUrl::hash($host, $clean))->where('site_id', $site->id)->first();
        }

        // Wird gerade neu geholt, hat aber schon einen Stand → den zeigen
        // (nicht, wenn der neue Stand eine Weiterleitung ist: der alte Inhalt passt nicht mehr dazu)
        return $page && ($page->status === 'done' || ($page->s3_key && $page->status === 'pending' && $page->mime !== 'redirect')) ? $page : null;
    }

    private function alternatives(string $path): array
    {
        $alts = [];
        if (! str_ends_with($path, '/')) {
            $alts[] = $path . '/';
        }
        $dir = str_ends_with($path, '/') ? $path : $path . '/';
        foreach (['index.html', 'index.htm', 'index.php', 'index.shtml', 'default.htm', 'default.asp', 'main.html', 'home.html', 'portal.php', 'forum/', 'forums/'] as $f) {
            $alts[] = $dir . $f;
        }

        return $alts;
    }

    private function siteFor(string $host): ?WaybackSite
    {
        return $this->publicSites()->first(fn ($s) => $s->domain === $host || ($s->include_subdomains && str_ends_with($host, '.' . $s->domain)));
    }

    private function publicSites()
    {
        return Cache::remember('wayback:sites', 300, fn () => WaybackSite::where('is_public', true)->get(['id', 'domain', 'include_subdomains', 'is_public', 'title']));
    }

    private function hosts(): array
    {
        return Cache::remember('wayback:hosts', 300, fn () => WaybackPage::query()
            ->whereIn('site_id', WaybackSite::where('is_public', true)->pluck('id'))
            ->distinct()->pluck('host')->all());
    }
}
