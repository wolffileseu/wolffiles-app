<?php

namespace App\Notifications;

use App\Models\ServerOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ServerTerminated extends Notification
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
            ->subject(__('mail.terminated_subject', ['server' => $this->order->server_name]))
            ->greeting(__('mail.hi', ['name' => $notifiable->name]))
            ->line(__('mail.terminated_line', ['server' => $this->order->server_name]))
            ->line(__('mail.terminated_hint'))
            ->action(__('mail.terminated_action'), route('hosting.index'));
    }

    public function toArray($notifiable): array
    {
        return [
            'type' => 'server_terminated',
            'order_id' => $this->order->id,
            'server_name' => $this->order->server_name,
            'message' => __('mail.terminated_short', ['server' => $this->order->server_name]),
        ];
    }
}
