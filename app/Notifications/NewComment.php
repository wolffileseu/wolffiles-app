<?php

namespace App\Notifications;

use Illuminate\Support\Str;
use App\Models\Comment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewComment extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Comment $comment,
        public string $commentableTitle,
        public string $commentableUrl
    ) {}

    public function via(object $notifiable): array
    {
        return method_exists($notifiable, 'notificationChannels')
            ? $notifiable->notificationChannels('comments')
            : ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('mail.comment_subject', ['title' => $this->commentableTitle]))
            ->greeting(__('mail.hi', ['name' => $notifiable->name]))
            ->line(__('mail.comment_line', ['user' => $this->comment->user->name, 'title' => $this->commentableTitle]))
            ->line("\"{$this->comment->body}\"")
            ->action(__('mail.view'), $this->commentableUrl)
            ->line(__('mail.thanks_member'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'comment_id' => $this->comment->id,
            'actor_id' => $this->comment->user?->id,
            'commenter_name' => $this->comment->user->name,
            'commentable_title' => $this->commentableTitle,
            'body' => Str::limit($this->comment->body, 100),
            'url' => $this->commentableUrl,
        ];
    }
}
