<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Private Nachricht vom Bot an einen Discord-Nutzer, direkt über die REST-API.
 * Liefert ein Ergebnis statt einer Exception, damit weder Token noch Antworttexte in Logs oder failed_jobs landen.
 */
class DiscordDm
{
    /** 50007: Nachrichten gesperrt, 50278: kein gemeinsamer Server, 50033 und 10013: Konto gibt es nicht */
    private const CLOSED = [50007 => 'closed', 50278 => 'closed', 50033 => 'account', 10013 => 'account'];

    /**
     * @return array{0: 'sent'|'retry'|'closed'|'failed', 1: int|string|null} Ergebnis und dazu: Sekunden bis zum nächsten Versuch
     *                                                                        (null = selbst wählen), Grund (closed|account) oder HTTP-Status
     */
    public function send(string $discordId, array $payload, string $nonce): array
    {
        $key = "staff-dm:channel:{$discordId}";

        try {
            if (! $channel = Cache::get($key)) {
                $response = $this->post('/users/@me/channels', ['recipient_id' => $discordId]);
                $channel = $response->successful() ? $response->json('id') : null;
                if (! $channel) {
                    return $this->problem($response);
                }
                Cache::put($key, $channel, now()->addDays(30));
            }

            // Gleiche nonce: Discord legt die Nachricht bei einer Wiederholung nicht noch einmal an
            $response = $this->post("/channels/{$channel}/messages", $payload + ['nonce' => $nonce, 'enforce_nonce' => true]);
            if ($response->successful()) {
                return ['sent', null];
            }
            if ($response->status() === 404) {
                Cache::forget($key);

                return ['retry', null];
            }

            return $this->problem($response);
        } catch (ConnectionException) {
            return ['retry', null];
        }
    }

    private function post(string $path, array $data): Response
    {
        return Http::withToken((string) config('support.discord.bot_token'), 'Bot')
            ->withUserAgent('DiscordBot (https://wolffiles.eu, 1.0)')
            ->connectTimeout(3)->timeout(8)->withoutRedirecting()
            ->post(config('support.discord.api_base').$path, $data);
    }

    private function problem(Response $response): array
    {
        $code = $response->json('code');

        return match (true) {
            $response->status() === 429 => ['retry', (int) ceil((float) ($response->json('retry_after') ?? $response->header('Retry-After') ?: 5)) + 1],
            $response->serverError() => ['retry', null],
            is_int($code) && isset(self::CLOSED[$code]) => ['closed', self::CLOSED[$code]],
            default => ['failed', $response->status().(is_int($code) ? "/{$code}" : '')],
        };
    }
}
