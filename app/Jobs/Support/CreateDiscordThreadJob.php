<?php

namespace App\Jobs\Support;

use App\Models\Support\Ticket;
use App\Services\Support\DiscordSupportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class CreateDiscordThreadJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public array $backoff = [10, 60, 300];

    public function __construct(public int $ticketId) {}

    public function handle(DiscordSupportService $discord): void
    {
        $ticket = Ticket::with('category')->find($this->ticketId);

        if (! $ticket || $ticket->discord_thread_id || ! $discord->isConfigured()) {
            return;
        }

        $channelId = $ticket->category?->discord_channel_id;

        if (! $channelId) {
            Log::info('support.discord.no_channel', ['ticket' => $ticket->public_id]);

            return;
        }

        $threadId = $discord->createPrivateThread($channelId, $ticket);

        if (! $threadId) {
            $this->release(30);

            return;
        }

        $ticket->forceFill(['discord_thread_id' => $threadId])->saveQuietly();

        // Ersteller in den Thread holen, wenn wir seine Discord-ID kennen
        $discordUserId = $ticket->discord_user_id ?? $ticket->user?->discord_id;

        if ($discordUserId) {
            $discord->addThreadMember($threadId, $discordUserId);
        }

        // Eroeffnungsnachricht: Betreff + erste Nachricht
        $first = $ticket->publicMessages()->first();

        $intro = "**{$ticket->subject}**\n\n".($first?->body ?? '');
        $discord->postMessage($threadId, $intro);

        if ($first) {
            $first->forceFill(['sync_status' => 'synced'])->saveQuietly();
        }
    }
}
