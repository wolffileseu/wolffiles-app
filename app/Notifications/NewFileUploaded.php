<?php

namespace App\Notifications;

use App\Models\File;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewFileUploaded extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public File $file,
        public User $uploader
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('mail.upload_subject', ['title' => $this->file->title]))
            ->greeting(__('mail.upload_greeting'))
            ->line(__('mail.upload_line', ['user' => $this->uploader->name]))
            ->line(__('mail.upload_title', ['title' => $this->file->title]))
            ->line(__('mail.upload_category', ['name' => $this->file->category->name ?? '-']))
            ->line(__('mail.upload_size', ['size' => number_format($this->file->file_size / 1024 / 1024, 1)]))
            ->action(__('mail.upload_review'), \App\Support\AdminUrl::to('files/' . $this->file->slug . '/edit'))
            ->line(__('mail.upload_hint'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'file_id' => $this->file->id,
            'file_title' => $this->file->title,
            'actor_id' => $this->uploader?->id,
            'uploader_name' => $this->uploader->name,
            'url' => \App\Support\AdminUrl::to('files/' . $this->file->slug . '/edit'),
        ];
    }
}
