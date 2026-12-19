<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DailyDigest extends Notification implements ShouldQueue
{
    use Queueable;

    private const MAX_LINES = 20;

    public function __construct(
        public string $date,
        public array $downloads = [],
        public array $comments = [],
        public array $ratings = [],
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("📬 Your Wolffiles summary for {$this->date}")
            ->greeting("Hi {$notifiable->name}!")
            ->line("Here is what happened with your uploads on {$this->date}:");

        if ($this->comments) {
            $mail->line('**💬 New comments (' . count($this->comments) . ')**');
            foreach (array_slice($this->comments, 0, self::MAX_LINES) as $c) {
                $mail->line("• {$c['user']} on \"{$c['title']}\": {$c['body']}");
            }
            $this->more($mail, count($this->comments));
        }

        if ($this->ratings) {
            $mail->line('**⭐ New ratings (' . count($this->ratings) . ')**');
            foreach (array_slice($this->ratings, 0, self::MAX_LINES) as $r) {
                $mail->line("• {$r['user']} rated \"{$r['title']}\" {$r['rating']}/5");
            }
            $this->more($mail, count($this->ratings));
        }

        if ($this->downloads) {
            $total = array_sum(array_column($this->downloads, 'downloads'));
            $mail->line("**📥 Downloads ({$total})**");
            foreach (array_slice($this->downloads, 0, self::MAX_LINES) as $d) {
                $mail->line("• {$d['title']}: {$d['downloads']}");
            }
            $this->more($mail, count($this->downloads));
        }

        return $mail
            ->action('Notification settings', route('profile.settings') . '#section-notifs')
            ->line('You can change or turn off this summary in your profile settings.');
    }

    private function more(MailMessage $mail, int $count): void
    {
        if ($count > self::MAX_LINES) {
            $mail->line('… and ' . ($count - self::MAX_LINES) . ' more.');
        }
    }
}
