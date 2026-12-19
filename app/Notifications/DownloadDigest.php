<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DownloadDigest extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<int, object{id:int,title:string,slug:string,downloads:int}>  $files
     */
    public function __construct(
        public array $files,
        public string $date
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $total = array_sum(array_map(fn ($f) => (int) $f->downloads, $this->files));

        $mail = (new MailMessage)
            ->subject("📥 {$total} downloads of your files on {$this->date}")
            ->greeting("Hi {$notifiable->name}!")
            ->line("Here is your daily download summary for {$this->date}:");

        foreach (array_slice($this->files, 0, 25) as $f) {
            $mail->line("• **{$f->title}**: {$f->downloads}");
        }

        if (count($this->files) > 25) {
            $mail->line('… and ' . (count($this->files) - 25) . ' more files.');
        }

        return $mail
            ->action('Notification settings', route('profile.settings') . '#section-notifs')
            ->line('You can change or turn off this summary in your profile settings.');
    }
}
