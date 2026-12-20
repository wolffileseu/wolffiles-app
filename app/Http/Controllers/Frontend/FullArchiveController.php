<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Services\FullArchiveService;

/** Versteckter Download des Komplett-Archivs – nur mit geheimem Token. */
class FullArchiveController extends Controller
{
    public function show(string $token, FullArchiveService $archive)
    {
        abort_unless($archive->checkToken($token), 404);

        return response()
            ->view('frontend.archive.full', [
                'token' => $token,
                'state' => $archive->state(),
                'building' => $archive->isBuilding(),
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function download(string $token, FullArchiveService $archive)
    {
        abort_unless($archive->checkToken($token), 404);
        $url = $archive->downloadUrl();
        abort_unless($url, 404);
        $archive->countDownload();

        return redirect()->away($url)->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
