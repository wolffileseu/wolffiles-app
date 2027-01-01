<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WaybackPage;
use App\Models\WaybackSite;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lesender Zugriff auf das Wayback-Archiv für eigene Programme (Wissensserver). Nur öffentliche Seiten,
 * nur Text (HTML, Text, PDF), nichts, was der Virenscanner gesperrt oder noch nicht geprüft hat.
 */
class WaybackApiController extends Controller
{
    public const TYPES = ['text/html', 'application/xhtml+xml', 'text/plain', 'application/pdf'];

    private const MAX_SIZE = 20 * 1024 * 1024;

    public function sites(): JsonResponse
    {
        return $this->json(['results' => WaybackSite::where('is_public', true)->where('pages_done', '>', 0)->orderBy('id')
            ->get(['id', 'domain', 'title', 'category', 'source', 'status', 'pages_total', 'pages_done', 'first_capture', 'last_capture'])]);
    }

    /** Seitenliste einer Website, aufsteigend nach id; weiter mit ?after=<next>, bis next null ist. */
    public function pages(Request $request, int $site): JsonResponse
    {
        abort_unless(WaybackSite::where('is_public', true)->whereKey($site)->exists(), 404);
        $limit = max(1, min($request->integer('limit', 1000), 2000));
        // erst blättern, dann nach Art filtern: so bleibt die Abfrage am Index (site_id, status)
        $rows = WaybackPage::where('site_id', $site)->where('status', 'done')->where('id', '>', max(0, $request->integer('after')))
            ->orderBy('id')->limit($limit)->get(['id', 'host', 'path', 'timestamp', 'mime', 'digest', 'size', 'title', 'scan_status', 'scanned_at', 's3_key']);

        return $this->json([
            'results' => $rows->filter(fn (WaybackPage $p) => self::readable($p))
                ->map(fn (WaybackPage $p) => $p->only(['id', 'host', 'path', 'timestamp', 'mime', 'digest', 'size', 'title']))->values(),
            'next' => $rows->count() === $limit ? $rows->last()->id : null,
        ]);
    }

    /** Inhalt, wie er archiviert wurde. Immer als Download, damit ihn kein Browser als Seite von wolffiles.eu ausführt. */
    public function content(int $page): Response
    {
        $p = WaybackPage::with('site:id,is_public')->find($page);
        abort_unless($p && $p->status === 'done' && $p->site?->is_public && self::readable($p), 404);
        $stream = Storage::disk('s3')->readStream($p->s3_key);
        abort_unless($stream, 404);

        return response()->stream(function () use ($stream) {
            fpassthru($stream);
            is_resource($stream) && fclose($stream);
        }, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="wayback-' . $p->id . '.bin"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public static function readable(WaybackPage $p): bool
    {
        return $p->s3_key && $p->scanned_at && $p->scan_status !== 'blocked' && ($p->size ?? 0) <= self::MAX_SIZE
            && in_array(strtolower(trim(explode(';', (string) $p->mime)[0])), self::TYPES, true);
    }

    private function json(array $data): JsonResponse
    {
        return response()->json($data, 200, ['Cache-Control' => 'private, no-store'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
