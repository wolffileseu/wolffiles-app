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
            ->subject("{$stars} New rating for \"{$this->file->title}\"")
            ->greeting("Hi {$notifiable->name}!")
            ->line("{$this->rater->name} rated your file \"{$this->file->title}\" with {$this->rating}/5.")
            ->action('View File', route('files.show', $this->file))
            ->line('You can change or turn off these emails in your profile settings.');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'file_id'    => $this->file->id,
            'file_title' => $this->file->title,
            'rater_name' => $this->rater->name,
            'rating'     => $this->rating,
            'url'        => route('files.show', $this->file),
        ];
    }
}
