<?php

namespace App\Services\Support;

use App\Models\Support\Message;
use App\Models\Support\Ticket;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Ausgehende Discord-Kommunikation fuer das Ticketsystem.
 *
 * Laeuft bewusst direkt gegen die REST-API statt ueber den Node-Bot:
 * damit haengt die Zustellung nicht davon ab, ob PM2 gerade laeuft,
 * und Fehler koennen ueber die Queue sauber wiederholt werden.
 */
class DiscordSupportService
{
    protected string $base;
    protected ?string $token;

    public function __construct()
    {
        $this->base  = config('support.discord.api_base');
        $this->token = config('support.discord.bot_token');
    }

    public function isConfigured(): bool
    {
        return ! empty($this->token);
    }

    protected function request()
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('DISCORD_BOT_TOKEN is not configured');
        }

        return Http::withHeaders([
            'Authorization' => 'Bot '.$this->token,
            'Content-Type'  => 'application/json',
            'User-Agent'    => 'WolffilesSupport (https://wolffiles.eu, 1.0)',
        ])->timeout(15);
    }

    /**
     * Discord antwortet bei Rate-Limits mit 429 + retry_after (Sekunden).
     * Einmal warten und erneut versuchen; danach dem Job ueberlassen.
     */
    protected function send(string $method, string $path, array $payload = []): Response
    {
        $url = $this->base.$path;

        $response = $this->request()->{$method}($url, $payload);

        if ($response->status() === 429) {
            $wait = (float) ($response->json('retry_after') ?? 1);
            usleep((int) (min($wait, 5) * 1_000_000));
            $response = $this->request()->{$method}($url, $payload);
        }

        return $response;
    }

    // ------------------------------------------------------------ Threads

    /**
     * Legt einen privaten Thread an. Der Name enthaelt bewusst nur die
     * Ticket-ID -- der Betreff koennte sonst in der Sidebar-Vorschau leaken.
     */
    public function createPrivateThread(string $channelId, Ticket $ticket): ?string
    {
        $response = $this->send('post', "/channels/{$channelId}/threads", [
            'name'                  => $ticket->public_id,
            'type'                  => 12, // GUILD_PRIVATE_THREAD
            'invitable'             => false,
            'auto_archive_duration' => config('support.discord.auto_archive'),
        ]);

        if (! $response->successful()) {
            Log::warning('support.discord.thread_create_failed', [
                'ticket'  => $ticket->public_id,
                'channel' => $channelId,
                'status'  => $response->status(),
                'body'    => $response->body(),
            ]);

            return null;
        }

        return $response->json('id');
    }

    public function addThreadMember(string $threadId, string $userId): bool
    {
        $response = $this->send('put', "/channels/{$threadId}/thread-members/{$userId}");

        if (! $response->successful()) {
            Log::warning('support.discord.thread_member_failed', [
                'thread' => $threadId,
                'user'   => $userId,
                'status' => $response->status(),
            ]);
        }

        return $response->successful();
    }

    /**
     * Archivierte Threads nehmen keine Nachrichten an. Discord archiviert
     * automatisch nach der auto_archive_duration, deshalb vor jedem Post.
     */
    public function unarchive(string $threadId): void
    {
        $this->send('patch', "/channels/{$threadId}", ['archived' => false, 'locked' => false]);
    }

    public function closeThread(string $threadId, bool $lock = false): void
    {
        $this->send('patch', "/channels/{$threadId}", ['archived' => true, 'locked' => $lock]);
    }

    // ------------------------------------------------------------ Messages

    public function postMessage(string $channelId, string $content, array $embeds = [], array $components = []): ?string
    {
        $payload = ['content' => mb_substr($content, 0, 2000)];

        if ($embeds) {
            $payload['embeds'] = $embeds;
        }
        if ($components) {
            $payload['components'] = $components;
        }

        $response = $this->send('post', "/channels/{$channelId}/messages", $payload);

        if (! $response->successful()) {
            Log::warning('support.discord.message_failed', [
                'channel' => $channelId,
                'status'  => $response->status(),
                'body'    => $response->body(),
            ]);

            return null;
        }

        return $response->json('id');
    }

    public function editMessage(string $channelId, string $messageId, array $payload): bool
    {
        return $this->send('patch', "/channels/{$channelId}/messages/{$messageId}", $payload)->successful();
    }

    /** Staff-Antwort im Ticket-Thread. */
    public function postTicketReply(Ticket $ticket, Message $message): ?string
    {
        if (! $ticket->discord_thread_id) {
            return null;
        }

        $this->unarchive($ticket->discord_thread_id);

        $author = $message->author_label;
        $role   = $message->author_type === \App\Enums\Support\AuthorType::Staff ? ' (Support)' : '';
        $body   = "**{$author}**{$role}\n".$message->body;

        return $this->postMessage($ticket->discord_thread_id, $body);
    }

    // ------------------------------------------------------------ Alerts

    public function ticketEmbed(Ticket $ticket): array
    {
        $url = \App\Support\AdminUrl::to('support/tickets/'.$ticket->id.'/edit');

        return [
            'title'       => $ticket->public_id.' — '.mb_substr($ticket->subject, 0, 200),
            'url'         => $url,
            'description' => mb_substr(optional($ticket->messages()->first())->body ?? '', 0, 400),
            'color'       => config('support.discord.embed_color'),
            'fields'      => array_values(array_filter([
                ['name' => 'Category', 'value' => $ticket->category?->name ?? '—', 'inline' => true],
                ['name' => 'Priority', 'value' => $ticket->priority->label(), 'inline' => true],
                ['name' => 'Source',   'value' => $ticket->source->label(),   'inline' => true],
                ['name' => 'From',     'value' => mb_substr($ticket->requester_name, 0, 100), 'inline' => true],
                $ticket->assignee
                    ? ['name' => 'Assignee', 'value' => $ticket->assignee->name, 'inline' => true]
                    : null,
            ])),
            'timestamp'   => $ticket->created_at?->toIso8601String(),
        ];
    }

    /**
     * Link-Button statt Interaction-Button: funktioniert auch dann,
     * wenn der Node-Bot gerade nicht laeuft.
     */
    protected function panelButton(Ticket $ticket): array
    {
        return [[
            'type'       => 1,
            'components' => [[
                'type'  => 2,
                'style' => 5, // Link
                'label' => 'Open in panel',
                'url'   => \App\Support\AdminUrl::to('support/tickets/'.$ticket->id.'/edit'),
            ]],
        ]];
    }

    public function postTicketAlert(Ticket $ticket): ?string
    {
        $channel = config('support.discord.alert_channel_id');

        if (! $channel) {
            return null;
        }

        $mention = $ticket->category?->discord_role_id
            ? "<@&{$ticket->category->discord_role_id}> "
            : '';

        return $this->postMessage(
            $channel,
            $mention.'New ticket',
            [$this->ticketEmbed($ticket)],
            $this->panelButton($ticket),
        );
    }

    /**
     * Bestehendes Alert-Embed aktualisieren statt ein neues zu posten --
     * sonst laeuft der Staff-Channel bei jedem Statuswechsel voll.
     */
    public function refreshTicketAlert(Ticket $ticket): bool
    {
        $channel = config('support.discord.alert_channel_id');

        if (! $channel || ! $ticket->discord_alert_message_id) {
            return false;
        }

        $embed = $this->ticketEmbed($ticket);

        if ($ticket->assignee) {
            $embed['color'] = 0x2F9E44; // gruen = uebernommen
        }
        if (! $ticket->status->isOpen()) {
            $embed['color'] = 0x868E96; // grau = erledigt
        }

        return $this->editMessage($channel, $ticket->discord_alert_message_id, [
            'content'    => $ticket->status->isOpen() ? 'Ticket' : 'Ticket closed',
            'embeds'     => [$embed],
            'components' => $this->panelButton($ticket),
        ]);
    }
}
