<?php

namespace App\Notifications;

use App\Models\ServerOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ServerExpiryReminder extends Notification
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
        $subject = match(true) {
            $this->daysRemaining <= 1 => 'mail.expiry_subject_1',
            $this->daysRemaining <= 3 => 'mail.expiry_subject_3',
            default => 'mail.expiry_subject_7',
        };

        return (new MailMessage)
            ->subject(__($subject, ['server' => $this->order->server_name]))
            ->greeting(__('mail.hi', ['name' => $notifiable->name]))
            ->line(__('mail.expiry_line', ['server' => $this->order->server_name, 'slots' => $this->order->slots, 'days' => $this->daysRemaining]))
            ->line(__('mail.expiry_date', ['date' => $this->order->paid_until->format('d.m.Y H:i')]))
            ->line(__('mail.expiry_hint'))
            ->action(__('mail.renew'), route('hosting.renew', $this->order))
            ->line(__('mail.thanks_using'));
    }

    public function toArray($notifiable): array
    {
        return [
            'type' => 'server_expiry_reminder',
            'order_id' => $this->order->id,
            'server_name' => $this->order->server_name,
            'days_remaining' => $this->daysRemaining,
            'paid_until' => $this->order->paid_until->toDateString(),
            'message' => __('mail.expiry_short', ['server' => $this->order->server_name, 'days' => $this->daysRemaining]),
        ];
    }
}
