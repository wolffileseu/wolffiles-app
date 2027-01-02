<?php

namespace App\Services\Pm;

use App\Models\Pm\PmAttachment;
use App\Models\Pm\PmMessage;
use App\Models\User;
use App\Support\PmFileType;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Anhänge privater Nachrichten: prüfen, privat ablegen, Speicherplatz zählen. */
class PmAttachmentService
{
    private const MB = 1024 ** 2;

    /** @return list<UploadedFile> */
    public function fromRequest(Request $request): array
    {
        return array_values(array_filter(Arr::flatten(Arr::wrap($request->file('files'))), fn ($file) => $file instanceof UploadedFile));
    }

    /** Belegter Speicherplatz aller noch vorhandenen Anhänge dieses Absenders. */
    public function usedBytes(User $user): int
    {
        return (int) PmAttachment::where('user_id', $user->id)->whereNull('purged_at')->sum('file_size_bytes');
    }

    /**
     * Alle Fehler auf einmal, je Datei mit ihrem Namen.
     *
     * @param  list<UploadedFile>  $files
     * @return list<array{file: UploadedFile, name: string, mime: string, size: int}>
     *
     * @throws ValidationException
     */
    public function check(User $user, array $files): array
    {
        if (! $files) {
            return [];
        }
        $maxFiles = (int) config('pm.max_attachments_per_msg');
        if (count($files) > $maxFiles) {
            $this->fail([__('messages.dm_files_too_many', ['max' => $maxFiles])]);
        }

        $maxSize = config('pm.max_attachment_size_mb') * self::MB;
        [$checked, $errors, $total] = [[], [], 0];
        foreach ($files as $file) {
            $name = self::cleanName($file->getClientOriginalName());
            $extension = PmFileType::extension($name);
            $tooBig = in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
            $size = $file->isValid() ? (int) $file->getSize() : 0;
            $total += $size;

            $error = match (true) {
                $tooBig || $size > $maxSize => 'too_big',
                ! $file->isValid() => 'failed',
                $extension === null => 'type',
                $size === 0 => 'empty',
                default => null,
            };
            $mime = $error ? null : PmFileType::mime($file->getRealPath(), $extension);
            if ($error || ! $mime) {
                $errors[] = self::message($error ?? 'content', $name);

                continue;
            }
            $checked[] = ['file' => $file, 'name' => $name, 'mime' => $mime, 'size' => $size];
        }

        if ($total > config('pm.max_attachments_total_mb') * self::MB) {
            $errors[] = __('messages.dm_files_total', ['max' => self::megabytes('max_attachments_total_mb')]);
        }
        if ($errors) {
            $this->fail($errors);
        }
        $this->checkQuota($user, $total);

        return $checked;
    }

    /**
     * Legt Nachricht und Dateien zusammen an. Geht etwas schief, bleibt beides nicht zurück.
     *
     * @param  list<array{file: UploadedFile, name: string, mime: string, size: int}>  $checked
     * @param  Closure(): PmMessage  $createMessage
     */
    public function store(User $user, array $checked, Closure $createMessage): PmMessage
    {
        $name = config('pm.attachment_disk');
        $disk = Storage::disk($name);
        $stored = [];

        try {
            // Nacheinander je Nutzer: sonst überschreiten gleichzeitige Uploads zusammen den Speicherplatz
            return Cache::lock("pm-upload:{$user->id}", 120)->block(15, function () use ($user, $checked, $createMessage, $name, $disk, &$stored) {
                $this->checkQuota($user, array_sum(array_column($checked, 'size')));

                $rows = [];
                foreach ($checked as $item) {
                    // Zufälliger Name ohne Endung: der echte Name steht nur in der Datenbank
                    $path = now()->format('Y/m').'/'.Str::random(40);
                    $stored[] = $path;
                    $disk->putFileAs(dirname($path), $item['file'], basename($path));
                    [$width, $height] = str_starts_with($item['mime'], 'image/') ? (@getimagesize($item['file']->getRealPath()) ?: [null, null]) : [null, null];
                    $rows[] = [
                        'user_id' => $user->id, 'storage_disk' => $name, 'storage_path' => $path,
                        'original_filename' => $item['name'], 'mime_type' => $item['mime'], 'file_size_bytes' => $item['size'],
                        'sha256' => hash_file('sha256', $item['file']->getRealPath()), 'width' => $width, 'height' => $height,
                        'scan_status' => PmAttachment::WAITING, 'uploaded_at' => now(),
                    ];
                }

                $message = DB::transaction(function () use ($createMessage, $rows) {
                    $message = $createMessage();
                    $message->attachments()->createMany($rows);

                    return $message;
                });
                // pm:scan-attachments --new prüft jede Minute (nicht in der Warteschlange: dort reicht der Speicher für clamscan nicht)
                return $message;
            });
        } catch (Throwable $e) {
            // Ist die Datenbank weg, räumt pm:clean-attachments auf; gemeldet wird der erste Fehler
            if (! rescue(fn () => PmAttachment::whereIn('storage_path', $stored)->exists(), true)) {
                rescue(fn () => $disk->delete($stored));
            }
            if ($e instanceof LockTimeoutException) {
                $this->fail([__('messages.dm_files_server_error')]);
            }
            throw $e;
        }
    }

    /** Anzeigename: ohne Pfad, Steuer- und Richtungszeichen („exe.fdp“), höchstens 180 Zeichen mit Endung. */
    public static function cleanName(string $name): string
    {
        $name = preg_replace('/[\p{C}\p{Zl}\p{Zp}]+/u', '', mb_scrub($name));
        $name = preg_replace('/[\/\\\\:*?"<>|\s]+/u', ' ', $name);
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $name = trim($name, ' .');
        if (mb_strlen($name) > 180) {
            $name = mb_substr($name, 0, 170).'….'.mb_substr(pathinfo($name, PATHINFO_EXTENSION), 0, 8);
        }

        // Vor der Endung blieb nichts übrig
        return $name === $extension ? rtrim("file.{$extension}", '.') : $name;
    }

    /** Grenzen und Texte für das Formular. */
    public function form(User $user): array
    {
        $replace = fn (string $key, array $with = []) => __("messages.dm_files_{$key}", $with);

        return [
            'maxFiles' => (int) config('pm.max_attachments_per_msg'),
            'maxSize' => config('pm.max_attachment_size_mb') * self::MB,
            'maxTotal' => config('pm.max_attachments_total_mb') * self::MB,
            'types' => PmFileType::allowed(),
            'text' => [
                'empty_body' => __('messages.dm_reason_empty_body'),
                'too_many' => $replace('too_many', ['max' => config('pm.max_attachments_per_msg')]),
                'too_big' => self::message('too_big', ':name'),
                'type' => self::message('type', ':name'),
                'empty' => self::message('empty', ':name'),
                'total' => $replace('total', ['max' => self::megabytes('max_attachments_total_mb')]),
                'progress' => $replace('progress', ['percent' => ':percent']),
                'count' => $replace('count', ['count' => ':count']),
                'processing' => $replace('processing'),
                'remove' => $replace('remove', ['name' => ':name']),
                'network' => $replace('network'),
                'request_too_large' => $replace('request_too_large'),
                'session' => $replace('session'),
                'server_error' => $replace('server_error'),
            ],
        ];
    }

    private static function message(string $error, string $name): string
    {
        return __("messages.dm_files_{$error}", ['name' => $name] + ($error === 'too_big' ? ['max' => self::megabytes('max_attachment_size_mb')] : []));
    }

    public static function megabytes(string $key): string
    {
        return Number::fileSize(config("pm.{$key}") * self::MB);
    }

    private function checkQuota(User $user, int $more): void
    {
        $used = $this->usedBytes($user);
        if ($used + $more > config('pm.attachment_storage_user_mb') * self::MB) {
            $this->fail([__('messages.dm_files_quota', ['used' => Number::fileSize($used, maxPrecision: 1), 'max' => self::megabytes('attachment_storage_user_mb')])]);
        }
    }

    private function fail(array $messages): never
    {
        throw ValidationException::withMessages(['files' => $messages]);
    }
}
