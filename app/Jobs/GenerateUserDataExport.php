<?php

namespace App\Jobs;

use App\Models\FileList;
use App\Models\FileListItem;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use ZipArchive;

class GenerateUserDataExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public User $user) {}

    public function handle(): void
    {
        $data = [
            'profile' => [
                'username'   => $this->user->name,
                'email'      => $this->user->email,
                'registered' => $this->user->created_at?->toDateTimeString(),
            ],
            'uploads'      => $this->user->files()->select('id','title','description','created_at','download_count','file_size')->get()->toArray(),
            'forum_posts'  => method_exists($this->user, 'forumPosts') ? $this->user->forumPosts()->select('id','body','created_at')->get()->toArray() : [],
            'messages_sent'=> method_exists($this->user, 'sentMessages') ? $this->user->sentMessages()->select('id','subject','body','created_at')->get()->toArray() : [],
            'file_lists'   => $this->fileLists(),
        ];

        $tmpDir  = storage_path('app/exports');
        $tmpJson = $tmpDir . '/data_' . $this->user->id . '.json';
        $zipPath = $tmpDir . '/export_' . $this->user->id . '.zip';

        if (!is_dir($tmpDir)) mkdir($tmpDir, 0755, true);
        file_put_contents($tmpJson, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFile($tmpJson, 'wolffiles_daten.json');
        $zip->close();
        @unlink($tmpJson);

        cache()->put('data_export_' . $this->user->id, $zipPath, now()->addMinutes(30));
        $this->user->update(['data_export_ready' => 1]);
    }

    /** Eigene Listen; von nicht mehr verfügbaren Dateien steht nur die eigene Notiz darin. */
    private function fileLists(): array
    {
        return $this->user->fileLists()->with('items.file:id,title,slug,status,deleted_at')->orderBy('id')->get()->map(fn (FileList $list) => [
            'name' => $list->name,
            'description' => $list->description,
            'visibility' => $list->visibility,
            'created_at' => $list->created_at?->toDateTimeString(),
            'updated_at' => $list->updated_at?->toDateTimeString(),
            'files' => $list->items->map(fn (FileListItem $item) => [
                'title' => $item->isAvailable() ? $item->file->title : null,
                'url' => $item->isAvailable() ? route('files.show', $item->file) : null,
                'note' => $item->note,
                'added_at' => $item->created_at?->toDateTimeString(),
            ])->all(),
        ])->all();
    }
}
