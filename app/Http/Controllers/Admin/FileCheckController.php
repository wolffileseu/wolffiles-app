<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\File;
use App\Support\FileReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Datei zum Prüfen herunterladen, auch wenn sie noch wartet. Zählt nicht als Download. */
class FileCheckController extends Controller
{
    public function __invoke(Request $request, File $file): RedirectResponse
    {
        abort_unless($request->user()?->can('update', $file), 403);
        abort_if(! $file->file_path || FileReview::virusState($file) === 'found', 404);

        return redirect(Storage::disk('s3')->temporaryUrl($file->file_path, now()->addMinutes(10), [
            'ResponseContentDisposition' => 'attachment; filename="'.preg_replace('/[^\w.\-]/', '_', (string) $file->file_name).'"',
            'ResponseContentType' => 'application/octet-stream',
        ]));
    }
}
