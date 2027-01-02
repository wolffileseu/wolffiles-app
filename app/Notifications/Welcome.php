<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class Welcome extends Notification implements ShouldQueue
{
    use Queueable;

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('mail.welcome_subject'))
            ->greeting(__('mail.welcome_greeting', ['name' => $notifiable->name]))
            ->line(__('mail.welcome_intro'))
            ->line(__('mail.welcome_what'))
            ->line('• ' . __('mail.welcome_1'))
            ->line('• ' . __('mail.welcome_2'))
            ->line('• ' . __('mail.welcome_3'))
            ->line('• ' . __('mail.welcome_4'))
            ->action(__('mail.welcome_action'), route('home'))
            ->line(__('mail.welcome_end'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'message' => __('mail.welcome_subject'),
            'url' => route('home'),
        ];
    }
}
