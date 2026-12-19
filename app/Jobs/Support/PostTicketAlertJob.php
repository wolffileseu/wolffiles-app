<?php

namespace App\Jobs\Support;

use App\Models\Support\Ticket;
use App\Services\Support\DiscordSupportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PostTicketAlertJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public array $backoff = [10, 60, 300];

    public function __construct(public int $ticketId, public bool $refresh = false) {}

    public function handle(DiscordSupportService $discord): void
    {
        $ticket = Ticket::with(['category', 'assignee'])->find($this->ticketId);

        if (! $ticket || ! $discord->isConfigured()) {
            return;
        }

        if ($this->refresh && $ticket->discord_alert_message_id) {
            $discord->refreshTicketAlert($ticket);

            return;
        }

        if ($ticket->discord_alert_message_id) {
            return;
        }

        $messageId = $discord->postTicketAlert($ticket);

        if ($messageId) {
            $ticket->forceFill(['discord_alert_message_id' => $messageId])->saveQuietly();
        }
    }
}
