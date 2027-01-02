<?php

namespace App\Notifications;

use App\Models\ServerOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ServerTerminationWarning extends Notification
{
    use Queueable;

    public function __construct(
        protected ServerOrder $order,
        protected int $daysRemaining
    ) {}

    public function via($notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('mail.warning_subject', ['days' => $this->daysRemaining]))
            ->greeting(__('mail.hi', ['name' => $notifiable->name]))
            ->line(__('mail.warning_line', ['server' => $this->order->server_name, 'days' => $this->daysRemaining]))
            ->line(__('mail.warning_hint'))
            ->action(__('mail.warning_action'), route('hosting.renew', $this->order))
            ->line(__('mail.warning_last'));
    }

    public function toArray($notifiable): array
    {
        return [
            'type' => 'server_termination_warning',
            'order_id' => $this->order->id,
            'server_name' => $this->order->server_name,
            'days_remaining' => $this->daysRemaining,
            'message' => __('mail.warning_short', ['server' => $this->order->server_name, 'days' => $this->daysRemaining]),
        ];
    }
}
