<?php

namespace App\Notifications;

use App\Models\File;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class FileRated extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public File $file,
        public User $rater,
        public int $rating
    ) {}

    public function via(object $notifiable): array
    {
        return method_exists($notifiable, 'notificationChannels')
            ? $notifiable->notificationChannels('ratings')
            : ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $stars = str_repeat('★', $this->rating) . str_repeat('☆', 5 - $this->rating);

        return (new MailMessage)
            ->subject(__('mail.rated_subject', ['stars' => $stars, 'title' => $this->file->title]))
            ->greeting(__('mail.hi', ['name' => $notifiable->name]))
            ->line(__('mail.rated_line', ['user' => $this->rater->name, 'title' => $this->file->title, 'rating' => $this->rating]))
            ->action(__('mail.view_file'), route('files.show', $this->file))
            ->line(__('mail.settings_hint'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'file_id'    => $this->file->id,
            'file_title' => $this->file->title,
            'actor_id' => $this->rater?->id,
            'rater_name' => $this->rater->name,
            'rating'     => $this->rating,
            'url'        => route('files.show', $this->file),
        ];
    }
}
