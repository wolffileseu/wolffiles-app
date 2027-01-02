<?php

namespace App\Notifications;

use App\Models\ServerOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ServerSuspended extends Notification
{
    use Queueable;

    public function __construct(protected ServerOrder $order) {}

    public function via($notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('mail.suspended_subject', ['server' => $this->order->server_name]))
            ->greeting(__('mail.hi', ['name' => $notifiable->name]))
            ->line(__('mail.suspended_line', ['server' => $this->order->server_name]))
            ->line(__('mail.suspended_hint'))
            ->action(__('mail.suspended_action'), route('hosting.renew', $this->order))
            ->line(__('mail.suspended_contact'));
    }

    public function toArray($notifiable): array
    {
        return [
            'type' => 'server_suspended',
            'order_id' => $this->order->id,
            'server_name' => $this->order->server_name,
            'message' => __('mail.suspended_short', ['server' => $this->order->server_name]),
        ];
    }
}
