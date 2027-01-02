<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Pm\PmAdminAccessLog;
use App\Models\Pm\PmAttachment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Der einzige Weg zu den Anhängen privater Nachrichten. */
class PmAttachmentController extends Controller
{
    public function download(Request $request, PmAttachment $attachment): BinaryFileResponse
    {
        $this->authorizeReader($request, $attachment);
        abort_unless($attachment->downloadableBy($request->user()->id), 403, $this->reason($attachment));

        return $this->send($attachment);
    }

    public function preview(Request $request, PmAttachment $attachment): BinaryFileResponse
    {
        $this->authorizeReader($request, $attachment);
        abort_unless($attachment->hasPreview(), 404);

        return $this->send($attachment, true);
    }

    /** Aus dem Admin-Bereich: gleiches Recht wie für die Unterhaltung, jeder Abruf steht im Zugriffsprotokoll. */
    public function adminDownload(Request $request, PmAttachment $attachment): BinaryFileResponse
    {
        $conversation = $attachment->message?->conversation;
        abort_unless($conversation && $request->user()->can('view', $conversation), 403);
        abort_if(in_array($attachment->state(), ['infected', 'purged'], true), 403, $this->reason($attachment));

        PmAdminAccessLog::create([
            'admin_id' => $request->user()->id,
            'conversation_id' => $conversation->id,
            'message_id' => $attachment->message_id,
            'action' => 'view_message', // eigene Aktion bräuchte eine Änderung der enum-Spalte
            'reason' => "Downloading attachment #{$attachment->id} (sha256 {$attachment->sha256})",
            'admin_ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            'created_at' => now(),
        ]);

        return $this->send($attachment);
    }

    /** Dieselbe Regel wie beim Lesen: wer die Gruppe verlassen hat, sieht nichts mehr. Fremde erfahren nicht, dass es die Datei gibt. */
    private function authorizeReader(Request $request, PmAttachment $attachment): void
    {
        abort_unless((bool) $attachment->message?->conversation?->hasParticipant($request->user()->id), 404);
    }

    private function reason(PmAttachment $attachment): string
    {
        return $attachment->isPurged()
            ? __('site.message_expired_retention_period_of_days_days', ['days' => config('pm.retention_body_days', 180)])
            : __('messages.dm_file_'.$attachment->state());
    }

    /** Wird in Stücken gesendet, nie ganz in den Speicher gelesen. */
    private function send(PmAttachment $attachment, bool $inline = false): BinaryFileResponse
    {
        $path = Storage::disk($attachment->storage_disk)->path($attachment->storage_path);
        abort_if($attachment->isPurged() || ! is_file($path), 404);

        $response = response()->download($path, $attachment->original_filename, [
            'Content-Type' => $inline ? $attachment->mime_type : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'; sandbox",
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
        ], $inline ? 'inline' : 'attachment');
        $response->headers->set('Cache-Control', $inline ? 'private, max-age=600' : 'private, no-store');

        return $response;
    }
}
