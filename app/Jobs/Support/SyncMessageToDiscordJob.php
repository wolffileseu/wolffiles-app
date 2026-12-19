<?php

namespace App\Jobs\Support;

use App\Enums\Support\SyncStatus;
use App\Models\Support\Message;
use App\Services\Support\DiscordSupportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncMessageToDiscordJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;
    public array $backoff = [10, 60, 300, 900];

    public function __construct(public int $messageId) {}

    public function handle(DiscordSupportService $discord): void
    {
        $message = Message::with('ticket')->find($this->messageId);

        if (! $message) {
            return;
        }

        // Einzige erlaubte Quelle fuer diese Entscheidung
        if (! $message->isDeliverable()) {
            $message->forceFill(['sync_status' => SyncStatus::Skipped])->saveQuietly();

            return;
        }

        // Kam die Nachricht aus Discord, muss sie nicht zurueckgeschickt werden
        if ($message->discord_message_id) {
            $message->forceFill(['sync_status' => SyncStatus::Synced])->saveQuietly();

            return;
        }

        $ticket = $message->ticket;

        if (! $ticket?->discord_thread_id || ! $discord->isConfigured()) {
            $message->forceFill(['sync_status' => SyncStatus::Skipped])->saveQuietly();

            return;
        }

        $message->increment('sync_attempts');

        $discordMessageId = $discord->postTicketReply($ticket, $message);

        if (! $discordMessageId) {
            $message->forceFill([
                'sync_status' => SyncStatus::Failed,
                'sync_error'  => 'Discord API did not accept the message',
            ])->saveQuietly();

            $this->release(60);

            return;
        }

        $message->forceFill([
            'sync_status'        => SyncStatus::Synced,
            'sync_error'         => null,
            'discord_message_id' => $discordMessageId,
        ])->saveQuietly();
    }
}
