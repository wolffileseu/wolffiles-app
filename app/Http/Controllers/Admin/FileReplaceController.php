<?php

namespace App\Http\Controllers\Admin;

use App\Filament\Resources\FileResource;
use App\Http\Controllers\Controller;
use App\Models\File;
use App\Services\FileReplaceService;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;
use Throwable;

/**
 * Admin: Datei eines Eintrags austauschen. Eigene Seite statt Filament-Modal, weil der
 * Upload direkt (multipart) in S3 geht – so gehen auch Dateien über 64 MB.
 */
class FileReplaceController extends Controller
{
    public function show(Request $request, File $file)
    {
        abort_unless($request->user()?->can('update', $file), 403);

        return view('admin.file-replace', [
            'file' => $file,
            'backUrl' => FileResource::getUrl('edit', ['record' => $file]),
        ]);
    }

    public function store(Request $request, File $file, FileReplaceService $service)
    {
        abort_unless($request->user()?->can('update', $file), 403);

        $data = $request->validate([
            'file_s3_key' => ['required', 'string', 'max:512', 'regex:#^files/\d{4}/\d{2}/[0-9a-f-]{36}(\.[a-z0-9]{1,10})?$#'],
            'file_filename' => ['required', 'string', 'max:255'],
            'file_hash' => ['nullable', 'string', 'max:64'],
            'keep_old' => ['nullable', 'boolean'],
            'with_images' => ['nullable', 'boolean'],
            'version' => ['nullable', 'string', 'max:50'],
            'changelog' => ['nullable', 'string', 'max:5000'],
        ]);

        try {
            $service->replace(
                $file,
                $data['file_s3_key'],
                $data['file_filename'],
                (bool) ($data['keep_old'] ?? false),
                $data['version'] ?? null,
                $data['changelog'] ?? null,
                (bool) ($data['with_images'] ?? false),
                $data['file_hash'] ?? null,
            );
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->withErrors(['file_s3_key' => 'Austausch fehlgeschlagen: ' . $e->getMessage()]);
        }

        Notification::make()
            ->title('Datei ausgetauscht')
            ->body('Analyse, 3D-Vorschau und Virenscan laufen im Hintergrund neu; FastDL folgt innerhalb einer Stunde.')
            ->success()
            ->send();

        return redirect(FileResource::getUrl('edit', ['record' => $file->fresh()]));
    }
}
