<?php

namespace App\Notifications;

use App\Models\File;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DownloadMilestone extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public File $file,
        public int $milestone
    ) {}

    public function via(object $notifiable): array
    {
        return method_exists($notifiable, 'notificationChannels')
            ? $notifiable->notificationChannels('downloads')
            : ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('mail.milestone_subject', ['count' => $this->milestone, 'title' => $this->file->title]))
            ->greeting(__('mail.milestone_greeting', ['name' => $notifiable->name]))
            ->line(__('mail.milestone_line', ['title' => $this->file->title, 'count' => $this->milestone]))
            ->action(__('mail.view_file'), route('files.show', $this->file))
            ->line(__('mail.thanks_contributing'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'file_id' => $this->file->id,
            'file_title' => $this->file->title,
            'milestone' => $this->milestone,
            'url' => route('files.show', $this->file),
        ];
    }
}
