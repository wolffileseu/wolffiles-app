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
            ->subject(__('mail.digest_subject', ['date' => $this->date]))
            ->greeting(__('mail.hi', ['name' => $notifiable->name]))
            ->line(__('mail.digest_intro', ['date' => $this->date]));

        if ($this->comments) {
            $mail->line(__('mail.digest_comments', ['count' => count($this->comments)]));
            foreach (array_slice($this->comments, 0, self::MAX_LINES) as $c) {
                $mail->line('• ' . __('mail.digest_comment', ['user' => $c['user'], 'title' => $c['title'], 'body' => $c['body']]));
            }
            $this->more($mail, count($this->comments));
        }

        if ($this->ratings) {
            $mail->line(__('mail.digest_ratings', ['count' => count($this->ratings)]));
            foreach (array_slice($this->ratings, 0, self::MAX_LINES) as $r) {
                $mail->line('• ' . __('mail.digest_rating', ['user' => $r['user'], 'title' => $r['title'], 'rating' => $r['rating']]));
            }
            $this->more($mail, count($this->ratings));
        }

        if ($this->downloads) {
            $total = array_sum(array_column($this->downloads, 'downloads'));
            $mail->line(__('mail.digest_downloads', ['count' => $total]));
            foreach (array_slice($this->downloads, 0, self::MAX_LINES) as $d) {
                $mail->line("• {$d['title']}: {$d['downloads']}");
            }
            $this->more($mail, count($this->downloads));
        }

        return $mail
            ->action(__('mail.digest_settings'), route('profile.settings') . '#section-notifs')
            ->line(__('mail.digest_hint'));
    }

    private function more(MailMessage $mail, int $count): void
    {
        if ($count > self::MAX_LINES) {
            $mail->line(__('mail.digest_more', ['count' => $count - self::MAX_LINES]));
        }
    }
}
