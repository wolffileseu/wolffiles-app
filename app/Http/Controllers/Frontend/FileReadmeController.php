<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\File;
use App\Services\ReadmeCandidateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Schritt 2 nach dem Upload (und später jederzeit über die Dateiseite):
 * alle Text-/Readme-Dateien im Archiv anzeigen und die richtige auswählen.
 */
class FileReadmeController extends Controller
{
    public function edit(Request $request, File $file)
    {
        $this->authorizeReadme($file);
        @set_time_limit(300);

        $candidates = ReadmeCandidateService::forFile($file);
        $afterUpload = $request->query('after') === 'upload';

        if ($candidates === [] && $afterUpload) {
            return $this->finish($file, true);
        }

        // Vorauswahl: bisherige Wahl, sonst bester Vorschlag (readme.txt)
        $selected = 0;
        if ($file->readme_path !== null) {
            foreach ($candidates as $i => $c) {
                if ($c['path'] === $file->readme_path) {
                    $selected = $i;
                    break;
                }
            }
        } elseif ($file->readme_locked && $file->readme_content === null) {
            $selected = 'none';
        }

        return view('frontend.files.readme', [
            'file'        => $file,
            'candidates'  => $candidates,
            'selected'    => $selected,
            'afterUpload' => $afterUpload,
            'tooLarge'    => (int) $file->file_size > ReadmeCandidateService::MAX_SCAN_FILE_BYTES,
        ]);
    }

    public function update(Request $request, File $file): RedirectResponse
    {
        $this->authorizeReadme($file);
        $request->validate(['readme' => 'required|string|max:10']);

        $choice = $request->input('readme');
        $candidates = ReadmeCandidateService::forFile($file);
        $old = $file->readme_content;

        if ($choice === 'none') {
            $content = null;
            $path = null;
        } else {
            abort_unless(ctype_digit($choice) && isset($candidates[(int) $choice]), 422);
            $content = $candidates[(int) $choice]['content'];
            $path = $candidates[(int) $choice]['path'];
        }

        $data = ['readme_content' => $content, 'readme_path' => $path, 'readme_locked' => true];

        // Beschreibung nur anfassen, wenn sie leer ist oder bisher nur die alte Readme war
        if (blank($file->description) || ($old !== null && trim((string) $file->description) === trim($old))) {
            $data['description'] = $content;
        }

        $file->update($data);

        return $this->finish($file, $request->boolean('after_upload'), __('upload.readme_saved'));
    }

    private function finish(File $file, bool $afterUpload, ?string $message = null): RedirectResponse
    {
        if (! $afterUpload) {
            return redirect()->route('files.show', $file)->with('success', $message ?? __('upload.readme_saved'));
        }

        $file->refresh();

        return $file->isApproved()
            ? redirect()->route('files.show', $file)->with('success', __('messages.file_uploaded_success'))
            : redirect()->route('files.upload')->with('success', __('messages.file_uploaded_pending'));
    }

    private function authorizeReadme(File $file): void
    {
        $user = auth()->user();
        abort_unless($user && ($user->id === $file->user_id || $user->can('update_file')), 403);
        abort_unless(ReadmeCandidateService::supports($file->file_extension), 404);
    }
}
