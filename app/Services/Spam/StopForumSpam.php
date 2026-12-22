<?php

namespace App\Services\Spam;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Abfrage bei stopforumspam.com (kostenlos, ohne Schlüssel).
 * Datenschutz: E-Mail-Adressen werden nur als MD5-Hash gesendet (emailhash),
 * dazu IP und Benutzername. Fällt der Dienst aus, wird nichts blockiert.
 */
class StopForumSpam
{
    public const ENDPOINT = 'https://api.stopforumspam.org/api';

    /** Ab dieser Konfidenz (0–100) gilt ein Treffer als Spam. */
    public static function threshold(): float
    {
        return (float) config('services.stopforumspam.threshold', 50);
    }

    public static function enabled(): bool
    {
        return (bool) config('services.stopforumspam.enabled', true);
    }

    /**
     * Prüft eine Kombination aus IP, E-Mail und Name.
     *
     * @return array{score: float, ip: ?array, email: ?array, username: ?array}|null  null = Dienst nicht erreichbar
     */
    public function check(?string $ip, ?string $email, ?string $username): ?array
    {
        $res = $this->batch([['ip' => $ip, 'email' => $email, 'username' => $username]]);

        return $res[0] ?? null;
    }

    /**
     * Mehrere Einträge auf einmal (bis 15 pro Anfrage, wird intern aufgeteilt).
     *
     * @param  list<array{ip:?string,email:?string,username:?string}>  $items
     * @return array<int, array{score: float, ip: ?array, email: ?array, username: ?array}|null>
     */
    public function batch(array $items): array
    {
        $out = [];
        foreach (array_chunk($items, 15, true) as $chunk) {
            $query = [];
            foreach ($chunk as $it) {
                if ($ip = self::cleanIp($it['ip'] ?? null)) {
                    $query[] = 'ip[]=' . rawurlencode($ip);
                }
                if ($email = self::cleanEmail($it['email'] ?? null)) {
                    $query[] = 'emailhash[]=' . md5($email);
                }
                if (filled($it['username'] ?? null)) {
                    $query[] = 'username[]=' . rawurlencode(mb_substr($it['username'], 0, 100));
                }
            }

            $data = $query ? $this->request(implode('&', array_unique($query))) : ['success' => 1];

            foreach ($chunk as $i => $it) {
                if ($data === null) {
                    $out[$i] = null;

                    continue;
                }
                $ip = self::find($data['ip'] ?? [], self::cleanIp($it['ip'] ?? null));
                $em = ($e = self::cleanEmail($it['email'] ?? null)) ? self::find($data['emailhash'] ?? [], md5($e)) : null;
                $un = filled($it['username'] ?? null) ? self::find($data['username'] ?? [], mb_substr($it['username'], 0, 100)) : null;

                // Benutzernamen sind oft zufällig gleich („admin“, „Tom“): zählen nur,
                // wenn weder IP noch E-Mail bekannt sind, und dann nur zu einem Viertel.
                $score = max((float) ($ip['confidence'] ?? 0), (float) ($em['confidence'] ?? 0));
                if ($score == 0.0 && empty($ip['appears']) && empty($em['appears'])) {
                    $score = ((float) ($un['confidence'] ?? 0)) / 4;
                }

                $out[$i] = ['score' => round($score, 1), 'ip' => $ip, 'email' => $em, 'username' => $un];
            }
        }

        return $out;
    }

    private function request(string $query): ?array
    {
        return Cache::remember('sfs:' . md5($query), now()->addHours(12), function () use ($query) {
            try {
                $r = Http::timeout(5)->retry(2, 500)
                    ->withUserAgent('WolffilesSpamCheck/1.0')
                    ->get(self::ENDPOINT . '?json&confidence&' . $query);
                $json = $r->json();
                if (! $r->ok() || ! is_array($json) || (int) ($json['success'] ?? 0) !== 1) {
                    Log::warning('StopForumSpam: Antwort ungültig', ['status' => $r->status()]);

                    return null;
                }

                return $json;
            } catch (\Throwable $e) {
                Log::warning('StopForumSpam nicht erreichbar: ' . $e->getMessage());

                return null;
            }
        }) ?: null;
    }

    /** Bei mehreren Werten liefert die API Listen, bei einem Wert ein Objekt. */
    private static function find(array $section, ?string $value): ?array
    {
        if ($value === null || $section === []) {
            return null;
        }
        $rows = array_is_list($section) ? $section : [$section];
        foreach ($rows as $row) {
            if (is_array($row) && strcasecmp((string) ($row['value'] ?? ''), $value) === 0) {
                return array_intersect_key($row, array_flip(['appears', 'frequency', 'confidence', 'lastseen', 'country']));
            }
        }

        return null;
    }

    private static function cleanIp(?string $ip): ?string
    {
        if (! $ip || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }

        return $ip;
    }

    private static function cleanEmail(?string $email): ?string
    {
        $email = $email ? mb_strtolower(trim($email)) : null;

        return $email && str_contains($email, '@') ? $email : null;
    }
}
