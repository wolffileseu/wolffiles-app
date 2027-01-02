<?php

namespace App\Services\Omnibot;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Throwable;

/**
 * Das öffentliche Repository der Wegpunkte: lesen mit git (ohne Token), schreiben über die API von GitHub.
 * Fehlertexte laufen durch clean(), damit das Token nie in Protokollen oder im Admin-Bereich steht.
 */
class GitHub
{
    private const BRANCH = 'main';

    public function __construct(private Library $library) {}

    public static function repo(): string
    {
        return config('services.omnibot.github_repo') ?: 'wolffileseu/omnibot-waypoints';
    }

    private function token(): string
    {
        return (string) config('services.omnibot.github_token');
    }

    public static function clean(string $text): string
    {
        $token = (string) config('services.omnibot.github_token');
        $text = $token === '' ? $text : str_replace([$token, rawurlencode($token), base64_encode('x-access-token:'.$token)], '***', $text);

        return mb_strimwidth(mb_scrub(preg_replace(['~://[^/\s@]+@~', '/\b(gh[a-z]_|github_pat_)\w+/'], ['://***@', '***'], $text), 'UTF-8'), 0, 500, '…');
    }

    // ---- Lesen ----

    /** Holt den neuesten Stand. @return array{commit: string, files: array<string, string>} Pfad => Kennung */
    public function fetch(): array
    {
        $dir = $this->library->root('repo.git');
        $url = config('services.omnibot.clone_url') ?: 'https://github.com/'.self::repo().'.git';
        if (! is_file($dir.'/HEAD')) {
            $this->git(['clone', '--quiet', '--bare', '--single-branch', '--branch', self::BRANCH, $url, $dir], null);
        }
        $this->git(['fetch', '--quiet', $url, '+refs/heads/'.self::BRANCH.':refs/heads/'.self::BRANCH]);

        $files = [];
        foreach (explode("\0", $this->git(['ls-tree', '-r', '-z', self::BRANCH, '--', ...$this->folders()])) as $row) {
            // „100644 blob <Kennung>\t<Pfad>“; Verknüpfungen (120000) bleiben draußen
            if (preg_match('~^100\d{3} blob ([0-9a-f]{40})\t(.+)$~s', $row, $m) && in_array(dirname($m[2]), $this->folders(), true) && Library::safeName(basename($m[2]))) {
                $files[$m[2]] = $m[1];
            }
        }

        return ['commit' => trim($this->git(['rev-parse', self::BRANCH])), 'files' => $files];
    }

    /** Inhalte zu Kennungen, in Stücken. @param list<string> $shas @return iterable<string, string> */
    public function contents(array $shas): iterable
    {
        foreach (array_chunk(array_values(array_unique($shas)), 300) as $chunk) {
            $out = $this->git(['cat-file', '--batch'], $this->library->root('repo.git'), implode("\n", $chunk)."\n");
            for ($at = 0; $at < strlen($out);) {
                $end = strpos($out, "\n", $at);
                [$sha, $type, $size] = explode(' ', substr($out, $at, $end - $at)) + [1 => '', 2 => 0];
                if ($type !== 'blob') {
                    throw new RuntimeException("Inhalt {$sha} fehlt im Repository");
                }
                yield $sha => substr($out, $end + 1, (int) $size);
                $at = $end + 2 + (int) $size;
            }
        }
    }

    /** Woher jede Datei stammt und wann sie zuletzt geändert wurde. @return array<string, array{origin: string, date: string}> */
    public function history(): array
    {
        $log = $this->git(['-c', 'core.quotePath=false', 'log', '--no-renames', '--name-only', '--format=%x01%cs%x09%s', self::BRANCH]);
        $last = $first = [];
        $paths = [];
        foreach (explode("\x01", $log) as $commit) { // neueste zuerst
            $lines = explode("\n", $commit);
            [$date, $subject] = explode("\t", array_shift($lines), 2) + [1 => ''];
            $origin = match (true) {
                (bool) preg_match('/wolffiles\.eu|^Add \w+ waypoints?\b/i', $subject) => 'upload',
                str_contains($subject, 'SVN') => 'svn',
                default => 'github',
            };
            foreach ($lines as $path) {
                if (Library::safeName(basename($path))) {
                    $last[$path] ??= $date;
                    $paths[$path] = true;
                    // Ältester Auftritt des Namens, auch wenn die Datei damals woanders lag
                    $first[(str_starts_with($path, 'rtcw/') ? 'rtcw/' : '').strtolower(basename($path))] = $origin;
                }
            }
        }
        $out = [];
        foreach ($paths as $path => $_) {
            $out[$path] = ['origin' => $first[(str_starts_with($path, 'rtcw/') ? 'rtcw/' : '').strtolower(basename($path))], 'date' => $last[$path]];
        }

        return $out;
    }

    /** @return list<string> */
    private function folders(): array
    {
        $out = [];
        foreach (Library::FOLDERS as $game => $folders) {
            foreach ($folders as $folder) {
                $out[] = "{$game}/{$folder}";
            }
        }

        return $out;
    }

    private function git(array $args, ?string $dir = '', ?string $input = null): string
    {
        $dir = $dir === '' ? $this->library->root('repo.git') : $dir;
        $result = Process::timeout(600)->env(['GIT_TERMINAL_PROMPT' => '0', 'LC_ALL' => 'C'])->input($input)
            ->run(['git', ...($dir === null ? [] : ['--git-dir='.$dir]), ...$args]);
        if (! $result->successful()) {
            throw new RuntimeException(self::clean('git '.$args[0].': '.trim($result->errorOutput())));
        }

        return $result->output();
    }

    // ---- Schreiben ----

    /**
     * Legt alle Dateien mit einem einzigen Commit ab: entweder alle oder keine.
     *
     * @param  array<string, string>  $write  Pfad => Inhalt
     * @param  list<string>  $delete  Dateien, die dadurch ersetzt werden
     * @param  array<string, string>  $known  Pfad => Kennung, wie wir das Repository kennen
     * @return string Commit
     */
    public function publish(array $write, array $delete, array $known, string $message): string
    {
        if ($this->token() === '') {
            throw new RuntimeException('GITHUB_TOKEN fehlt');
        }
        $head = $this->ok($this->api()->get('git/ref/heads/'.self::BRANCH))->json('object.sha');
        $base = $this->ok($this->api()->get("git/commits/{$head}"))->json('tree.sha');
        $tree = $this->ok($this->api()->get("git/trees/{$base}", ['recursive' => 1]));
        if ($tree->json('truncated')) {
            throw new RuntimeException('GitHub liefert den Dateibaum nicht vollständig');
        }
        $remote = array_column($tree->json('tree'), 'sha', 'path');
        foreach ([...array_keys($write), ...$delete] as $path) {
            // Hat dort inzwischen jemand etwas geändert, darf es nicht überschrieben werden
            if (($remote[$path] ?? null) !== ($known[$path] ?? null)) {
                throw new StaleRepository("{$path} ist auf GitHub neuer als hier. Bitte zuerst abgleichen.");
            }
        }

        $entries = [];
        foreach ($write as $path => $data) {
            $sha = $this->ok($this->api()->post('git/blobs', ['content' => base64_encode($data), 'encoding' => 'base64']))->json('sha');
            $entries[] = ['path' => $path, 'mode' => '100644', 'type' => 'blob', 'sha' => $sha];
        }
        foreach (array_intersect($delete, array_keys($remote)) as $path) {
            $entries[] = ['path' => $path, 'mode' => '100644', 'type' => 'blob', 'sha' => null];
        }
        $new = $this->ok($this->api()->post('git/trees', ['base_tree' => $base, 'tree' => $entries]))->json('sha');
        $commit = $this->ok($this->api()->post('git/commits', ['message' => $message, 'tree' => $new, 'parents' => [$head]]))->json('sha');
        $this->ok($this->api()->patch('git/refs/heads/'.self::BRANCH, ['sha' => $commit, 'force' => false]));

        return (string) $commit;
    }

    /** Wie bisher ein Release je Veröffentlichung. Klappt es nicht, sind die Dateien trotzdem da. */
    public function release(string $name, string $body): void
    {
        $number = max(4035, (int) $this->library->read('revision.txt')) + 1;
        try {
            $this->ok($this->api()->post('releases', ['tag_name' => "r{$number}", 'target_commitish' => self::BRANCH, 'name' => "r{$number} - {$name}", 'body' => $body]));
            $this->library->write('revision.txt', (string) $number);
        } catch (Throwable $e) {
            Log::warning('Omnibot: Release r'.$number.' fehlt: '.self::clean($e->getMessage()));
        }
    }

    private function api(): PendingRequest
    {
        return Http::withToken($this->token())->acceptJson()->timeout(30)->connectTimeout(10)->baseUrl('https://api.github.com/repos/'.self::repo());
    }

    private function ok(Response $response): Response
    {
        if (! $response->successful()) {
            throw new RuntimeException(self::clean('GitHub antwortet '.$response->status().': '.($response->json('message') ?? '')));
        }

        return $response;
    }
}
