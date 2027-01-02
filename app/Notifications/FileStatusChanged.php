<?php

namespace App\Notifications;

use App\Models\File;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class FileStatusChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public File $file,
        public string $status,
        public ?string $reason = null
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__($this->status === 'approved' ? 'mail.approved_subject' : 'mail.rejected_subject', ['title' => $this->file->title]));

        if ($this->status === 'approved') {
            $mail->greeting(__('mail.approved_greeting'))
                ->line(__('mail.approved_line', ['title' => $this->file->title]))
                ->action(__('mail.view_file'), route('files.show', $this->file));
        } else {
            $mail->greeting(__('mail.rejected_greeting'))
                ->line(__('mail.rejected_line', ['title' => $this->file->title]))
                ->line(__('mail.reason', ['reason' => $this->reason ?? '-']))
                ->line(__('mail.rejected_hint'));
        }

        return $mail->line(__('mail.thanks_contributing'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'file_id' => $this->file->id,
            'file_title' => $this->file->title,
            'status' => $this->status,
            'reason' => $this->reason,
        ];
    }
}
