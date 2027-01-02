<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Services\SitemapBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/** Gibt die fertigen Dateien aus, gebaut werden sie von „sitemap:build“ (stündlich). */
class SitemapController extends Controller
{
    public function index(Request $request): Response
    {
        $file = SitemapBuilder::dir().'/index.xml';
        if (! is_file($file)) {
            // Nur beim allerersten Aufruf nach der Einrichtung; wer währenddessen kommt, versucht es später wieder
            $lock = Cache::lock('sitemap:build', 300);
            if (! $lock->get()) {
                return response('', 503)->header('Retry-After', '120');
            }
            try {
                is_file($file) || app(SitemapBuilder::class)->build();
            } finally {
                $lock->release();
            }
        }

        return $this->send($request, $file);
    }

    public function part(Request $request, string $part): Response
    {
        return $this->send($request, SitemapBuilder::dir()."/{$part}.xml");
    }

    private function send(Request $request, string $file): Response
    {
        $xml = is_file($file) ? file_get_contents($file) : false;
        abort_if($xml === false, 404);

        $response = response($xml, 200, ['Content-Type' => 'application/xml; charset=utf-8', 'Cache-Control' => 'public, max-age=3600']);
        $response->setEtag(md5($xml))->isNotModified($request); // 304 spart den Download

        return $response;
    }
}
