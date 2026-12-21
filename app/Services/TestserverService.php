<?php

namespace App\Services;

use Throwable;
use App\Models\TestserverMod;
use DB;
use ZipArchive;
use App\Models\Testserver;
use App\Models\TestserverSession;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use App\Models\File as FileModel;
use App\Models\TestserverLoadedMap;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TestserverService
{
    protected string $baseUrl;
    protected string $apiKey;

    public function __construct()
    {
        $this->baseUrl = rtrim(config('services.pterodactyl.url', 'https://panel.wolffiles.eu'), '/');
        $this->apiKey  = config('services.pterodactyl.api_key', '');
    }

    /**
     * Spielabhängige Werte: Basis-Ordner im Container, FastDL-Spiel, Standard-Maps.
     */
    public function profile(Testserver $server): array
    {
        if ($server->game() === 'rtcw') {
            return [
                'game'         => 'rtcw',
                'dir'          => '/main',
                'fastdl'       => 'rtcw',
                'base_mod'     => 'main',
                'category'     => 'rtcw-maps-mp',
                'parent'       => 'rtcw',
                'fallback_map' => 'mp_beach',
                'config'       => 'server.cfg',
                'vanilla'      => ['mp_assault', 'mp_base', 'mp_beach', 'mp_castle', 'mp_chateau', 'mp_dam', 'mp_depot',
                                   'mp_destruction', 'mp_ice', 'mp_keep', 'mp_rocket', 'mp_sub', 'mp_tram',
                                   'mp_trenchtoast', 'mp_village'],
            ];
        }

        return [
            'game'         => 'et',
            'dir'          => '/etmain',
            'fastdl'       => 'et',
            'base_mod'     => 'etmain',
            'category'     => 'maps',
            'parent'       => 'et',
            'fallback_map' => 'oasis',
            'config'       => 'etl_server.cfg',
            'vanilla'      => ['oasis', 'goldrush', 'radar', 'railgun', 'battery', 'fueldump', 'siwa', 'airport', 'beach', 'et_ice'],
        ];
    }

    /** RtCW-Multiplayer-Basispakete (liegen privat in storage/app/rtcw-paks). */
    public const RTCW_BASE_PAKS = ['mp_bin', 'mp_pak0', 'mp_pak1', 'mp_pak2', 'mp_pak3', 'mp_pak4', 'mp_pak5',
        'mp_pakmaps0', 'mp_pakmaps1', 'mp_pakmaps2', 'mp_pakmaps3', 'mp_pakmaps4', 'mp_pakmaps5', 'mp_pakmaps6'];

    /**
     * Sorgt dafür, dass ein RtCW-Server die Basis-Pakete hat: fehlende werden über S3
     * (privat, signierte URL) per Pterodactyl-Pull in /main gelegt – wie die Maps.
     * Kein öffentlicher Download, kein Umweg über wolffiles.eu (Cloudflare).
     *
     * @return array{success:bool, pulled:array<int,string>, error?:string}
     */
    public function ensureBasePaks(Testserver $server): array
    {
        if ($server->game() !== 'rtcw') {
            return ['success' => true, 'pulled' => []];
        }
        $have = array_map('strtolower', array_column($this->listContainerFiles($server->pterodactyl_uuid, '/main'), 'name'));
        $s3 = \Storage::disk('s3');
        $pulled = [];
        foreach (self::RTCW_BASE_PAKS as $pak) {
            $name = $pak . '.pk3';
            if (in_array($name, $have, true)) continue;

            $key = 'testserver/base-paks/rtcw/' . $name;
            if (! $s3->exists($key)) {
                $local = storage_path('app/rtcw-paks/' . $name);
                if (! is_file($local)) {
                    return ['success' => false, 'pulled' => $pulled, 'error' => "{$name} fehlt in storage/app/rtcw-paks"];
                }
                $s3->writeStream($key, fopen($local, 'rb'));
            }
            if (! $this->pullFileToContainer($server->pterodactyl_uuid, $s3->temporaryUrl($key, now()->addMinutes(30)), '/main', $name)) {
                return ['success' => false, 'pulled' => $pulled, 'error' => "Pull von {$name} fehlgeschlagen"];
            }
            $pulled[] = $name;
        }
        if ($pulled) {
            \Log::info('Testserver: RtCW-Basispakete gepullt', ['server' => $server->name, 'paks' => $pulled]);
            sleep(min(30, 3 * count($pulled))); // Pull läuft asynchron im Panel
        }

        return ['success' => true, 'pulled' => $pulled];
    }

    /** MOD-Variable: Basis-Ordner des Spiels (etmain/main) = leer. */
    protected function modVar(Testserver $server, ?string $fsGame): string
    {
        return ($fsGame === null || $fsGame === $this->profile($server)['base_mod']) ? '' : $fsGame;
    }

    /* ─────────────────────────────────────────
     * Reservation Flow (Public Frontend → Job)
     * ─────────────────────────────────────────*/

    /**
     * Findet den nächsten freien Testserver oder null wenn alle belegt.
     */
    public function findAvailableServer(?string $game = null): ?Testserver
    {
        return Testserver::available()
            ->when($game, fn ($q) => $q->forGame($game))
            ->orderBy('slot_number')
            ->first();
    }

    /**
     * Erstellt eine neue Session-Reservierung.
     * Status: pending (Server muss noch konfiguriert + restartet werden)
     */
    public function reserveSession(
        Testserver $server,
        string $mapSlug,
        string $modName,
        string $ipAddress,
        ?string $userAgent = null,
        ?int $userId = null,
        ?string $countryCode = null,
        ?int $mapFileId = null,
        ?string $mapPk3Filename = null,
    ): TestserverSession {
        return TestserverSession::create([
            'testserver_id'    => $server->id,
            'user_id'          => $userId,
            'ip_address'       => $ipAddress,
            'user_agent'       => $userAgent,
            'country_code'     => $countryCode,
            'mod_name'         => $modName,
            'map_slug'         => $mapSlug,
            'map_file_id'      => $mapFileId,
            'map_pk3_filename' => $mapPk3Filename,
            'connect_address'  => $server->connect_string, // accessor
            'status'           => 'pending',
            // session_token + connect_password werden vom Model auto-generiert
        ]);
    }

    /**
     * Markiert Server als reserviert (sperrt für andere Sessions).
     */
    public function lockServer(Testserver $server): bool
    {
        return $server->update([
            'status'         => 'reserving',
            'last_session_at'=> now(),
        ]);
    }

    /* ─────────────────────────────────────────
     * Pterodactyl API (Power, Variables, Status)
     * ─────────────────────────────────────────*/

    public function setStartupVariable(string $uuid, string $key, string $value): bool
    {
        try {
            $response = Http::withHeaders($this->headers())
                ->put("{$this->baseUrl}/api/client/servers/{$uuid}/startup/variable", [
                    'key'   => $key,
                    'value' => $value,
                ]);

            if (!$response->successful()) {
                Log::warning("Testserver: setStartupVariable failed", [
                    'uuid' => $uuid, 'key' => $key,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
            }
            return $response->successful();
        } catch (Throwable $e) {
            Log::error("Testserver: setStartupVariable exception: {$e->getMessage()}");
            return false;
        }
    }

    public function setStartupVariables(string $uuid, array $variables): bool
    {
        $allOk = true;
        foreach ($variables as $key => $value) {
            if (!$this->setStartupVariable($uuid, $key, (string) $value)) {
                $allOk = false;
            }
        }
        return $allOk;
    }

    public function powerSignal(string $uuid, string $signal): bool
    {
        // signal: start | stop | restart | kill
        try {
            $response = Http::withHeaders($this->headers())
                ->post("{$this->baseUrl}/api/client/servers/{$uuid}/power", [
                    'signal' => $signal,
                ]);
            return $response->successful() || $response->status() === 204;
        } catch (Throwable $e) {
            Log::error("Testserver: powerSignal exception: {$e->getMessage()}");
            return false;
        }
    }

    public function getResources(string $uuid): ?array
    {
        try {
            $response = Http::withHeaders($this->headers())
                ->get("{$this->baseUrl}/api/client/servers/{$uuid}/resources");
            return $response->successful() ? $response->json('attributes') : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    public function sendCommand(string $uuid, string $command): bool
    {
        try {
            $response = Http::withHeaders($this->headers())
                ->post("{$this->baseUrl}/api/client/servers/{$uuid}/command", [
                    'command' => $command,
                ]);
            return $response->successful() || $response->status() === 204;
        } catch (Throwable $e) {
            Log::error("Testserver: sendCommand exception: {$e->getMessage()}");
            return false;
        }
    }

    /* ─────────────────────────────────────────
     * High-Level Operations
     * ─────────────────────────────────────────*/

    /**
     * Konfiguriert den Server mit den Session-Parametern (Variables setzen)
     * und triggert einen Restart. Das ist der Hauptcall im LaunchJob.
     */
    public function applySessionAndRestart(TestserverSession $session): bool
    {
        $server = $session->testserver;
        $uuid   = $server->pterodactyl_uuid;

        // 1. Pro Mod den richtigen CONFIG_FILE wählen
        $mod = TestserverMod::where('fs_game_dir', $session->mod_name)->first();
        $configFile = $mod?->default_config_file ?: $this->profile($server)['config'];

        // 2. BSP-Name aus loaded-maps holen (echter Map-Name, nicht slug)
        $loaded = TestserverLoadedMap::where('testserver_id', $session->testserver_id)->first();
        $mapName = $loaded?->bsp_name ?: $session->map_slug;

        $vars = [
            'MAP'             => $mapName,
            'MOD'             => $this->modVar($server, $session->mod_name),
            'CONFIG_FILE'     => $configFile,
            'SERVER_PASSWORD' => $session->connect_password,
            'SERVER_NAME'     => "^7Wolffiles.eu ^8| ^7Testserver ^5#" . $server->slot_number,
        ];

        if (!$this->setStartupVariables($uuid, $vars)) {
            $session->update([
                'status'        => 'failed',
                'error_message' => 'Failed to set Pterodactyl startup variables',
            ]);
            return false;
        }

        // 2. Status: launching
        $session->update([
            'status'     => 'launching',
            'started_at' => now(),
        ]);

        // 3. Restart triggern
        if (!$this->powerSignal($uuid, 'restart')) {
            $session->update([
                'status'        => 'failed',
                'error_message' => 'Failed to send restart signal',
            ]);
            return false;
        }

        return true;
    }

    /**
     * Markiert Session als active und setzt expires_at.
     * Wird aufgerufen nachdem Server-Status "running" bestätigt ist.
     */
    public function activateSession(TestserverSession $session): void
    {
        $session->update([
            'status'     => 'active',
            'started_at' => $session->started_at ?? now(),
            'expires_at' => now()->addMinutes($session->testserver->max_session_minutes),
        ]);

        $session->testserver->update([
            'status'         => 'active',
            'total_sessions' => $session->testserver->total_sessions + 1,
        ]);
    }

    /**
     * Beendet Session und resettet Server auf Default-Mod/Map.
     */
    public function endSession(TestserverSession $session, string $reason = 'expired'): bool
    {
        $server = $session->testserver;
        $uuid   = $server->pterodactyl_uuid;

        // 1. Session markieren
        $session->update([
            'status'   => 'expiring',
            'ended_at' => now(),
        ]);

        // 2. Server-Variablen auf Default zurücksetzen
        $this->setStartupVariables($uuid, [
            'MAP'             => $server->default_map,
            'MOD'             => $this->modVar($server, $server->default_mod),
            'CONFIG_FILE'     => $server->default_config,
            'SERVER_PASSWORD' => '',
            'SERVER_NAME'     => "^7Wolffiles.eu ^8| ^7Testserver ^5#" . $server->slot_number . " ^2(frei)",
        ]);

        // 3. Server in Idle-Mode bringen (random Map + Mod, kein Password)
        //    Server bleibt running im Master-Browser sichtbar
        $this->enterIdleMode($server);

        // 4. Finalisieren
        $session->update(['status' => $reason]); // expired | cancelled | failed
        $server->update(['status' => 'idle']);

        return true;
    }

    /* ─────────────────────────────────────────
     * Rate-Limiting
     * ─────────────────────────────────────────*/

    public function hasReachedRateLimit(string $ipAddress, int $maxPerHour = 2, int $maxPerDay = 6): array
    {
        $hourCount = TestserverSession::forIp($ipAddress)
            ->where('created_at', '>=', now()->subHour())
            ->count();

        $dayCount = TestserverSession::forIp($ipAddress)
            ->where('created_at', '>=', now()->subDay())
            ->count();

        return [
            'limited'        => $hourCount >= $maxPerHour || $dayCount >= $maxPerDay,
            'hour_count'     => $hourCount,
            'hour_max'       => $maxPerHour,
            'day_count'      => $dayCount,
            'day_max'        => $maxPerDay,
            'cooldown_until' => $hourCount >= $maxPerHour
                ? TestserverSession::forIp($ipAddress)->latest()->first()?->created_at?->addHour()
                : null,
        ];
    }

    public function hasActiveSession(string $ipAddress): ?TestserverSession
    {
        return TestserverSession::forIp($ipAddress)
            ->active()
            ->latest()
            ->first();
    }

    /* ─────────────────────────────────────────
     * Helpers
     * ─────────────────────────────────────────*/


    /* ─────────────────────────────────────────
     * MAP AUTO-LOADER (S3 → Pterodactyl Container)
     * ─────────────────────────────────────────*/

    /**
     * Stellt sicher, dass die Map im Container vorhanden ist.
     * - Wenn bereits geladen + selbe Map → skip (cache hit)
     * - Wenn andere Map geladen → alte löschen, neue laden
     * - Wenn nichts geladen → neue laden
     * - Wenn Map in pak0/1/2 (vanilla) → keine Aktion, vermerken
     */
    public function ensureMapLoaded(Testserver $server, string $mapSlug): array
    {
        $profile = $this->profile($server);
        $dir = $profile['dir'];
        if ($profile['game'] === 'rtcw') {
            $base = $this->ensureBasePaks($server);
            if (! $base['success']) {
                return ['success' => false, 'error' => 'RtCW-Basispakete: ' . ($base['error'] ?? 'unbekannt')];
            }
        }
        // Vanilla-Maps, die in den Basis-Paketen des Spiels schon drin sind
        $vanillaMaps = $profile['vanilla'];
        if (in_array(strtolower($mapSlug), $vanillaMaps, true)) {
            $existing = TestserverLoadedMap::where('testserver_id', $server->id)->first();
            $newCount = ($existing && $existing->map_slug === $mapSlug)
                ? $existing->use_count + 1
                : 1;
            TestserverLoadedMap::updateOrCreate(
                ['testserver_id' => $server->id],
                [
                    'map_slug'      => $mapSlug,
                    'bsp_name'      => $mapSlug,
                    'pk3_filenames' => [],
                    'source'        => 'vanilla',
                    'loaded_at'     => now(),
                    'last_used_at'  => now(),
                    'use_count'     => $newCount,
                ]
            );
            return ['success' => true, 'cached' => true, 'source' => 'vanilla'];
        }

        // Bereits geladene Map?
        $current = TestserverLoadedMap::where('testserver_id', $server->id)->first();
        if ($current && $current->map_slug === $mapSlug) {
            $current->increment('use_count');
            $current->update(['last_used_at' => now()]);
            return ['success' => true, 'cached' => true, 'source' => 'cache'];
        }

        // Map-File aus Wolffiles-DB suchen
        $file = FileModel::where('slug', $mapSlug)
            ->whereHas('category', function ($q) use ($profile) {
                $q->where('slug', $profile['category'])
                  ->whereHas('parent', fn ($p) => $p->where('slug', $profile['parent']));
            })
            ->where('status', 'approved')
            ->first();

        if (!$file || !$file->file_path) {
            \Log::warning("Map-Loader: Map nicht in Wolffiles-DB", ['slug' => $mapSlug]);
            return ['success' => false, 'error' => "Map '{$mapSlug}' nicht im Wolffiles-Katalog"];
        }

        // Alte Map-PK3s löschen (falls eine drin war)
        if ($current && !empty($current->pk3_filenames)) {
            $this->deleteFilesFromContainer(
                $server->pterodactyl_uuid,
                $dir,
                $current->pk3_filenames
            );
            \Log::info("Map-Loader: Alte Map geloescht", [
                'server' => $server->name,
                'old_map' => $current->map_slug,
                'files' => $current->pk3_filenames,
            ]);
        }

        // Signed URL erstellen
        $signedUrl = \Storage::disk('s3')->temporaryUrl(
            $file->file_path,
            now()->addMinutes(10)
        );

        $ext = strtolower(pathinfo($file->file_path, PATHINFO_EXTENSION));
        $beforeFiles = $this->listContainerFiles($server->pterodactyl_uuid, $dir);
        $beforePk3Names = array_column(
            array_filter($beforeFiles, fn($f) => str_ends_with(strtolower($f['name']), '.pk3')),
            'name'
        );
        // Default-BSP-Source ist das Original-File. Archive-Branches überschreiben das.
        $bspSourcePath = $file->file_path;

        if ($ext === 'pk3') {
            // ── DIRECT-PK3: kein Decompress nötig ──
            // FastDL filename hat Vorrang (matched mit dem was Client-side erwartet wird)
            $fastdl = DB::table('fastdl_files')
                ->where('wolffiles_file_id', $file->id)
                ->where('is_active', 1)
                ->orderByDesc('id')
                ->first();

            // Self-Healing: Wenn kein FastDL-Eintrag, BSP-Name aus PK3 extrahieren + Auto-Sync
            if (!$fastdl) {
                $bsp = $this->extractBspNameFromPk3($file->file_path);
                if ($bsp) {
                    // Filename = BSP-Name + .pk3 (mit Original-Casing soweit möglich)
                    $autoFilename = $this->guessOriginalPk3Name($file->file_path, $bsp);
                    \Log::info('Map-Loader: Auto-Sync FastDL-Eintrag', [
                        'wolffiles_file_id' => $file->id,
                        'bsp' => $bsp,
                        'filename' => $autoFilename,
                    ]);
                    // FastDL Base-Directory für ET finden
                    $etBaseDir = DB::table('fastdl_directories')
                        ->join('fastdl_games', 'fastdl_games.id', '=', 'fastdl_directories.game_id')
                        ->where('fastdl_games.slug', $profile['fastdl'])
                        ->where('fastdl_directories.is_base', 1)
                        ->select('fastdl_directories.id')
                        ->first();
                    if ($etBaseDir) {
                        // Check ob's schon einen Eintrag mit diesem Filename gibt (andere Map-Version)
                        $existing = DB::table('fastdl_files')
                            ->where('directory_id', $etBaseDir->id)
                            ->where('filename', $autoFilename)
                            ->first();
                        if ($existing) {
                            // Existiert schon - aktualisieren falls neuere Version
                            $existingFile = FileModel::find($existing->wolffiles_file_id);
                            if (!$existingFile || $file->created_at > $existingFile->created_at) {
                                DB::table('fastdl_files')
                                    ->where('id', $existing->id)
                                    ->update([
                                        's3_path' => $file->file_path,
                                        'file_size' => $file->file_size ?? 0,
                                        'source' => 'auto_loader',
                                        'wolffiles_file_id' => $file->id,
                                        'is_active' => 1,
                                        'updated_at' => now(),
                                    ]);
                                \Log::info('Map-Loader: FastDL-Eintrag UPDATED (neuere Version)', [
                                    'fastdl_id' => $existing->id,
                                    'old_wolf_id' => $existing->wolffiles_file_id,
                                    'new_wolf_id' => $file->id,
                                ]);
                            } else {
                                \Log::info('Map-Loader: FastDL-Eintrag existiert (alt-er ist neuer)', [
                                    'fastdl_id' => $existing->id,
                                ]);
                            }
                            $fastdl = DB::table('fastdl_files')->find($existing->id);
                        } else {
                            $newId = DB::table('fastdl_files')->insertGetId([
                                'directory_id' => $etBaseDir->id,
                                'filename' => $autoFilename,
                                's3_path' => $file->file_path,
                                'file_size' => $file->file_size ?? 0,
                                'source' => 'auto_loader',
                                'wolffiles_file_id' => $file->id,
                                'is_active' => 1,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                            $fastdl = DB::table('fastdl_files')->find($newId);
                        }
                    }
                }
            }

            $pk3Filename = $fastdl?->filename ?: basename($file->file_path);
            $pullOk = $this->pullFileToContainer(
                $server->pterodactyl_uuid,
                $signedUrl,
                $dir,
                $pk3Filename
            );
            if (!$pullOk) {
                return ['success' => false, 'error' => 'Pterodactyl Pull-API failed (PK3 direct)'];
            }
            \Log::info("Map-Loader: Direct-PK3 gepullt", ['file' => $pk3Filename]);
            sleep(3);

        } elseif ($ext === 'zip') {
            // ── ZIP-ARCHIVE: Pull + Decompress ──
            $zipFilename = $mapSlug . '_' . time() . '.zip';
            $pullOk = $this->pullFileToContainer(
                $server->pterodactyl_uuid,
                $signedUrl,
                $dir,
                $zipFilename
            );
            if (!$pullOk) {
                return ['success' => false, 'error' => 'Pterodactyl Pull-API failed (ZIP)'];
            }
            sleep(2);

            $decompressOk = $this->decompressInContainer(
                $server->pterodactyl_uuid,
                $dir,
                $zipFilename
            );
            if (!$decompressOk) {
                $this->deleteFilesFromContainer($server->pterodactyl_uuid, $dir, [$zipFilename]);
                return ['success' => false, 'error' => 'Pterodactyl Decompress failed'];
            }
            sleep(1);
            $this->deleteFilesFromContainer($server->pterodactyl_uuid, $dir, [$zipFilename]);

        } elseif (in_array($ext, ['rar', '7z', 'zip'], true)) {
            // ── ARCHIVE: PK3 extrahieren + per S3-Pull in Container ──
            $md = is_array($file->extracted_metadata)
                ? $file->extracted_metadata
                : json_decode($file->extracted_metadata ?? '[]', true);
            $containedPk3s = $md['contained_pk3s'] ?? [];

            if (empty($containedPk3s)) {
                return ['success' => false, 'error' => 'Archive enthaelt keine PK3 (nur Waypoints/Skripte)'];
            }

            $pk3InArchive = $containedPk3s[0];
            $pk3Filename  = basename($pk3InArchive);
            \Log::info('Map-Loader: Archive enthaelt PK3', ['archive' => $file->file_path, 'pk3' => $pk3InArchive]);

            // 1. Extract PK3 lokal
            $extracted = $this->extractPk3FromArchive($file->file_path, $pk3InArchive, $ext);
            if (!$extracted || !file_exists($extracted)) {
                return ['success' => false, 'error' => 'PK3 konnte nicht aus Archiv extrahiert werden'];
            }

            // 2. Extracted PK3 nach S3 hochladen (fuer FastDL + Pterodactyl-Pull)
            $s3PathForFastdl = 'fastdl/extracted/' . $pk3Filename;
            try {
                \Storage::disk('s3')->put($s3PathForFastdl, file_get_contents($extracted));
            } catch (Throwable $e) {
                @unlink($extracted);
                \Log::error('S3-Upload extracted PK3 failed: ' . $e->getMessage());
                return ['success' => false, 'error' => 'S3-Upload der PK3 fehlgeschlagen'];
            }

            $extractedSize = filesize($extracted) ?: 0;
            @unlink($extracted);

            // 3. Pterodactyl Pull von der S3-URL (gleiches Pattern wie direct-PK3)
            $signedUrl2 = \Storage::disk('s3')->temporaryUrl($s3PathForFastdl, now()->addMinutes(10));
            $pullOk = $this->pullFileToContainer(
                $server->pterodactyl_uuid,
                $signedUrl2,
                $dir,
                $pk3Filename
            );
            if (!$pullOk) {
                return ['success' => false, 'error' => 'Pterodactyl Pull-API failed (Archive-PK3)'];
            }
            \Log::info('Map-Loader: Archive-PK3 gepullt', ['file' => $pk3Filename]);
            sleep(3);

            // BSP-Name aus der extrahierten PK3 lesen, nicht aus dem RAR/ZIP
            $bspSourcePath = $s3PathForFastdl;

            // 4. Auto-Sync FastDL-Eintrag
            $etBaseDir = DB::table('fastdl_directories')
                ->join('fastdl_games', 'fastdl_games.id', '=', 'fastdl_directories.game_id')
                ->where('fastdl_games.slug', $profile['fastdl'])
                ->where('fastdl_directories.is_base', 1)
                ->select('fastdl_directories.id')
                ->first();
            if ($etBaseDir) {
                $existing = DB::table('fastdl_files')
                    ->where('directory_id', $etBaseDir->id)
                    ->where('filename', $pk3Filename)
                    ->first();
                if (!$existing) {
                    DB::table('fastdl_files')->insert([
                        'directory_id' => $etBaseDir->id,
                        'filename' => $pk3Filename,
                        's3_path' => $s3PathForFastdl,
                        'file_size' => $extractedSize,
                        'source' => 'archive_extract',
                        'wolffiles_file_id' => $file->id,
                        'is_active' => 1,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    \Log::info('Map-Loader: Auto-Sync FastDL fuer Archive', ['filename' => $pk3Filename]);
                }
            }

        } else {
            // Unbekannte Extension
            // (oft Bot-Waypoints, Installer). Wir versuchen einen
            // FastDL-Eintrag der Map zu finden ueber den slug.
            $fastdlAlt = DB::table('fastdl_files')
                ->where('filename', 'like', '%' . str_replace(['-', '_'], '%', $mapSlug) . '%.pk3')
                ->where('is_active', 1)
                ->orderByDesc('id')
                ->first();
            if ($fastdlAlt) {
                \Log::info('Map-Loader: Found alt-FastDL fuer .' . $ext . ' upload', [
                    'slug' => $mapSlug,
                    'alt_filename' => $fastdlAlt->filename,
                ]);
                $signedUrl = \Storage::disk('s3')->temporaryUrl(
                    $fastdlAlt->s3_path,
                    now()->addMinutes(10)
                );
                $pullOk = $this->pullFileToContainer(
                    $server->pterodactyl_uuid,
                    $signedUrl,
                    $dir,
                    $fastdlAlt->filename
                );
                if ($pullOk) {
                    sleep(3);
                    $afterFiles = $this->listContainerFiles($server->pterodactyl_uuid, $dir);
                    $afterPk3s = array_filter($afterFiles, fn($f) => str_ends_with(strtolower($f['name']), '.pk3'));
                    $newPk3s = array_filter($afterPk3s, fn($f) => !in_array($f['name'], $beforePk3Names));
                    $newPk3Names = array_values(array_column($newPk3s, 'name'));
                    $totalBytes = array_sum(array_column($newPk3s, 'size'));
                    $bspName = $this->extractBspNameFromPk3($fastdlAlt->s3_path) ?: $mapSlug;
                    TestserverLoadedMap::updateOrCreate(
                        ['testserver_id' => $server->id],
                        [
                            'map_slug' => $mapSlug,
                            'bsp_name' => $bspName,
                            'file_id'  => $file->id,
                            'pk3_filenames' => $newPk3Names,
                            'total_bytes'   => $totalBytes,
                            'source'        => 's3-alt',
                            'loaded_at'     => now(),
                            'last_used_at'  => now(),
                            'use_count'     => 1,
                        ]
                    );
                    return [
                        'success' => true,
                        'cached'  => false,
                        'source'  => 's3-alt',
                        'pk3s'    => $newPk3Names,
                        'size_mb' => round($totalBytes / 1024 / 1024, 1),
                    ];
                }
            }
            return ['success' => false, 'error' => "Diese Map liegt nur als .{$ext} vor (vermutlich Waypoints/Mappack). Bitte Map-Page wechseln auf die PK3-Version."];
        }

        // Welche PK3s sind neu hinzugekommen?
        $afterFiles = $this->listContainerFiles($server->pterodactyl_uuid, $dir);
        $afterPk3s = array_filter($afterFiles, fn($f) => str_ends_with(strtolower($f['name']), '.pk3'));
        $newPk3s = array_filter($afterPk3s, fn($f) => !in_array($f['name'], $beforePk3Names));
        $newPk3Names = array_values(array_column($newPk3s, 'name'));
        $totalBytes = array_sum(array_column($newPk3s, 'size'));

        // BSP-Name aus PK3 extrahieren (nutzt bspSourcePath - bei Archives die extrahierte PK3)
        $bspName = $this->extractBspNameFromPk3($bspSourcePath);
        if (!$bspName) {
            $bspName = $mapSlug;
            \Log::warning("Map-Loader: BSP-Name fallback auf slug", ['slug' => $mapSlug, 'source' => $bspSourcePath]);
        }

        // DB-Tracking aktualisieren
        TestserverLoadedMap::updateOrCreate(
            ['testserver_id' => $server->id],
            [
                'map_slug'      => $mapSlug,
                'bsp_name'      => $bspName,
                'file_id'       => $file->id,
                'pk3_filenames' => $newPk3Names,
                'total_bytes'   => $totalBytes,
                'source'        => 's3',
                'loaded_at'     => now(),
                'last_used_at'  => now(),
                'use_count'     => 1,
            ]
        );

        \Log::info("Map-Loader: Map geladen", [
            'server' => $server->name,
            'map' => $mapSlug,
            'bsp' => $bspName,
            'pk3s' => $newPk3Names,
            'size_mb' => round($totalBytes / 1024 / 1024, 1),
        ]);

        return [
            'success'   => true,
            'cached'    => false,
            'source'    => 's3',
            'pk3s'      => $newPk3Names,
            'size_mb'   => round($totalBytes / 1024 / 1024, 1),
        ];
    }

    /* ─────────────────────────────────────────
     * Low-Level Pterodactyl File API
     * ─────────────────────────────────────────*/


    /**
     * Extrahiert den ersten BSP-Filename aus der Map-ZIP auf S3.
     * Wird lokal heruntergeladen (temp file), ZIP parsed, BSP-Name gefunden.
     * Returns: lowercase BSP-Name ohne maps/-Prefix und .bsp-Suffix
     *          z.B. "(um)arena" oder "ae_wizerness"
     */

    /**
     * Versucht den originalen PK3-Filename aus dem S3-PK3 zu lesen (mit Original-Casing).
     * Falls extraction failed, fallback auf $bspName + .pk3.
     */
    protected function guessOriginalPk3Name(string $s3Pk3Path, string $bspName): string
    {
        try {
            $url = \Storage::disk('s3')->temporaryUrl($s3Pk3Path, now()->addMinutes(2));
            $tmp = tempnam(sys_get_temp_dir(), 'pk3_name_');
            $bytes = @file_get_contents($url);
            if (!$bytes) {
                @unlink($tmp);
                return $bspName . '.pk3';
            }
            file_put_contents($tmp, $bytes);

            $pk3 = new ZipArchive();
            if ($pk3->open($tmp) !== true) {
                @unlink($tmp);
                return $bspName . '.pk3';
            }

            // Original-Casing aus BSP-Filename im PK3 holen
            $realBspName = null;
            for ($i = 0; $i < $pk3->numFiles; $i++) {
                $name = $pk3->getNameIndex($i);
                if (preg_match('#^maps/(.+)\\.bsp$#i', $name, $m)) {
                    $realBspName = $m[1]; // Original-Casing!
                    break;
                }
            }
            $pk3->close();
            @unlink($tmp);

            return ($realBspName ?: $bspName) . '.pk3';
        } catch (Throwable $e) {
            \Log::error('guessOriginalPk3Name failed: ' . $e->getMessage());
            return $bspName . '.pk3';
        }
    }


    /**
     * Extrahiert eine PK3 aus einem .rar/.7z/.zip Archiv (von S3).
     * Returns: lokaler temp-Pfad zur extrahierten PK3, oder null.
     */
    protected function extractPk3FromArchive(string $s3ArchivePath, string $pk3NameInArchive, string $archiveExt): ?string
    {
        try {
            // 1. Archive von S3 nach /tmp downloaden
            $url = \Storage::disk('s3')->temporaryUrl($s3ArchivePath, now()->addMinutes(5));
            $tmpArchive = tempnam(sys_get_temp_dir(), 'archive_') . '.' . $archiveExt;
            $bytes = @file_get_contents($url);
            if (!$bytes) {
                \Log::error('extractPk3FromArchive: Download from S3 failed', ['path' => $s3ArchivePath]);
                return null;
            }
            file_put_contents($tmpArchive, $bytes);

            // 2. Extract-Verzeichnis vorbereiten
            $extractDir = sys_get_temp_dir() . '/pk3_extract_' . uniqid();
            mkdir($extractDir, 0755, true);

            // 3. Je nach Format extrahieren
            $cmd = null;
            if ($archiveExt === 'rar') {
                // unrar e <archive> <file> <dest>/
                $cmd = sprintf('cd %s && /usr/bin/unrar e -y %s %s 2>&1',
                    escapeshellarg($extractDir),
                    escapeshellarg($tmpArchive),
                    escapeshellarg($pk3NameInArchive)
                );
            } elseif ($archiveExt === '7z') {
                $cmd = sprintf('cd %s && /usr/bin/7z e %s %s 2>&1',
                    escapeshellarg($extractDir),
                    escapeshellarg($tmpArchive),
                    escapeshellarg($pk3NameInArchive)
                );
            } elseif ($archiveExt === 'zip') {
                $cmd = sprintf('/usr/bin/unzip -j %s %s -d %s 2>&1',
                    escapeshellarg($tmpArchive),
                    escapeshellarg($pk3NameInArchive),
                    escapeshellarg($extractDir)
                );
            }

            if (!$cmd) {
                @unlink($tmpArchive);
                @rmdir($extractDir);
                return null;
            }

            $output = [];
            $rc = 0;
            exec($cmd, $output, $rc);
            @unlink($tmpArchive);

            $extractedPath = $extractDir . '/' . basename($pk3NameInArchive);
            if (!file_exists($extractedPath)) {
                \Log::error('extractPk3FromArchive: PK3 not found after extract', [
                    'expected' => $extractedPath,
                    'cmd' => $cmd,
                    'rc' => $rc,
                    'output' => implode("\n", $output),
                ]);
                @rmdir($extractDir);
                return null;
            }

            // Datei aus tempdir an finalen tempnam-Ort verschieben damit Cleanup geht
            $finalTmp = tempnam(sys_get_temp_dir(), 'extracted_pk3_');
            rename($extractedPath, $finalTmp);
            @rmdir($extractDir);

            return $finalTmp;
        } catch (Throwable $e) {
            \Log::error('extractPk3FromArchive failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Uploadet eine lokale Datei in einen Pterodactyl-Container (POST /files/write).
     */
    protected function uploadFileToContainer(string $uuid, string $containerDir, string $filename, string $localPath): bool
    {
        try {
            $baseUrl = rtrim(config('services.pterodactyl.url'), '/');
            $apiKey  = config('services.pterodactyl.api_key');

            $url = $baseUrl . '/api/client/servers/' . $uuid . '/files/write?file=' . urlencode($containerDir . '/' . $filename);
            $contents = file_get_contents($localPath);
            if ($contents === false) return false;

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $apiKey,
                'Accept' => 'Application/vnd.pterodactyl.v1+json',
                'Content-Type' => 'application/octet-stream',
            ])->withBody($contents, 'application/octet-stream')
              ->timeout(120)
              ->put($url);

            return $response->status() === 204;
        } catch (Throwable $e) {
            \Log::error('uploadFileToContainer failed: ' . $e->getMessage());
            return false;
        }
    }



    /**
     * Aktuelle Spielerzahl auf dem Server (via Pterodactyl resources API).
     */
    public function getPlayerCount(string $uuid): int
    {
        try {
            // ETLegacy exposed via UDP - wir parsen rcon "status" oder UDP getinfo
            // Einfachster Weg: getstatus via UDP
            $info = $this->getServerInfo($uuid);
            return (int) ($info['clients'] ?? 0);
        } catch (Throwable $e) {
            return 0;
        }
    }

    /**
     * Holt Server-Info via UDP getinfo (clients, hostname, map, etc.)
     */
    public function getServerInfo(string $uuid): array
    {
        try {
            $server = Testserver::where('pterodactyl_uuid', $uuid)->first();
            if (!$server) return [];

            $sock = @stream_socket_client(
                "udp://{$server->connect_ip}:{$server->connect_port}",
                $errno, $errstr, 2
            );
            if (!$sock) return [];

            fwrite($sock, "\xff\xff\xff\xffgetinfo\n");
            stream_set_timeout($sock, 2);
            $resp = fread($sock, 4096);
            fclose($sock);

            // Parse response: \xff\xff\xff\xffinfoResponse\n\key\value\key\value\
            $parsed = [];
            if (preg_match('/infoResponse\s+\\(.*)/s', $resp, $m)) {
                $pairs = explode('\\', $m[1]);
                for ($i = 0; $i < count($pairs) - 1; $i += 2) {
                    if (!empty($pairs[$i])) {
                        $parsed[$pairs[$i]] = $pairs[$i + 1] ?? '';
                    }
                }
            }
            return $parsed;
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * 30s Warning broadcasten + alle Spieler kicken.
     * Aufrufen VOR applySessionAndRestart wenn Idle-Server reserviert wird.
     */
    public function warnAndKickPlayers(string $uuid): void
    {
        try {
            $playerCount = $this->getPlayerCount($uuid);
            if ($playerCount === 0) {
                \Log::info('warnAndKickPlayers: skip (no players)', ['uuid' => $uuid]);
                return;
            }

            \Log::info('warnAndKickPlayers: triggering 30s warning', [
                'uuid' => $uuid,
                'players' => $playerCount,
            ]);

            $this->sendCommand($uuid, 'say ^1[!] ^7Server wird in ^330s ^7fuer Map-Test reserviert.');
            sleep(10);
            $this->sendCommand($uuid, 'say ^1[!] ^7Noch ^320s ^7- bitte verlasse den Server.');
            sleep(10);
            $this->sendCommand($uuid, 'say ^1[!] ^7Noch ^310s^7! Du wirst gleich gekickt.');
            sleep(10);

            // Alle Clients kicken
            $this->sendCommand($uuid, 'clientkick all');
            sleep(2);

            \Log::info('warnAndKickPlayers: done');
        } catch (Throwable $e) {
            \Log::error('warnAndKickPlayers failed: ' . $e->getMessage());
        }
    }

    /**
     * Server in Idle-Mode bringen: random map + random mod, kein password,
     * Server bleibt running -> im Server-Browser sichtbar
     */
    public function enterIdleMode(Testserver $server): bool
    {
        try {
            // 1. Random Mod aus erlaubten Mods (KEIN Duplikat mit anderen Idle-Servern)
            $profile = $this->profile($server);
            if ($profile['game'] === 'rtcw') {
                $this->ensureBasePaks($server); // neuer Server: Basispakete vor dem ersten Start
            }
            $allowedMods = $server->allowed_mod_slugs ?: [$profile['game'] === 'rtcw' ? 'rtcw-main' : 'legacy'];

            // Welche Mods laufen GERADE auf anderen idle-Servern?
            $modsInUse = Testserver::where('id', '!=', $server->id)
                ->where('enabled', true)
                ->where('status', 'idle')
                ->whereNotNull('current_idle_mod')
                ->pluck('current_idle_mod')
                ->toArray();

            // Verfügbare Mods = erlaubt - bereits-in-use
            $available = array_diff($allowedMods, $modsInUse);

            // Fallback: wenn alle Mods schon belegt, nimm den am wenigsten benutzten
            if (empty($available)) {
                $usage = array_count_values($modsInUse);
                $usageByMod = [];
                foreach ($allowedMods as $m) {
                    $usageByMod[$m] = $usage[$m] ?? 0;
                }
                $minUsage = min($usageByMod);
                $leastUsed = array_keys($usageByMod, $minUsage);
                $randomMod = $leastUsed[array_rand($leastUsed)];
            } else {
                $randomMod = $available[array_rand($available)];
            }

            // Tracking-Feld für nächsten Server setzen (sofort persistieren!)
            $server->current_idle_mod = $randomMod;
            $server->save();

            // 2. Random Map aus FastDL-Pool (mit Filter nach Mod-Compatibility)
            // Vanilla-Maps sind immer ok (Mappack, etc), Mod-spezifische Maps brauchen die richtige Engine
            $randomMap = $this->pickRandomIdleMap($randomMod, $profile['fastdl']);
            if (!$randomMap) {
                $randomMap = $profile['fallback_map']; // immer in den Basis-Paketen enthalten
            }

            \Log::info('Testserver: enterIdleMode', [
                'server' => $server->name,
                'slot'   => $server->slot_number,
                'mod'    => $randomMod,
                'map'    => $randomMap,
            ]);

            // 3. Map laden falls nicht-vanilla
            if (!in_array(strtolower($randomMap), $profile['vanilla'], true)) {
                // Map-Loader triggern - schickt PK3 in den Container
                $loadResult = $this->ensureMapLoaded($server, $randomMap);
                if (!$loadResult['success']) {
                    \Log::warning('Idle-Mode: Map-Load failed, fallback auf vanilla', [
                        'attempted' => $randomMap,
                        'error' => $loadResult['error'] ?? 'unknown',
                    ]);
                    $randomMap = $profile['fallback_map'];
                }
            }

            // 4. BSP-Name aus loaded_maps holen falls schon geladen
            $loaded = TestserverLoadedMap::where('testserver_id', $server->id)->first();
            $mapForPtero = $loaded?->bsp_name ?: $randomMap;

            // 5. Mod-Config-File holen
            $modModel = TestserverMod::where('slug', $randomMod)->first();
            $configFile = $modModel?->default_config_file ?: $profile['config'];
            $fsGameDir  = $modModel?->fs_game_dir ?: $randomMod;

            // 6. Startup-Variables setzen (kein Password!)
            $this->setStartupVariables($server->pterodactyl_uuid, [
                'MAP'             => $mapForPtero,
                'MOD'             => $this->modVar($server, $fsGameDir),
                'CONFIG_FILE'     => $configFile,
                'SERVER_PASSWORD' => '',
                'SERVER_NAME'     => "^7Wolffiles.eu ^8| ^7Public Test ^5#" . $server->slot_number . " ^aMap: " . $mapForPtero,
            ]);

            // 7. Restart (oder Start falls offline)
            $state = $this->getServerState($server->pterodactyl_uuid);
            if ($state === 'running') {
                $this->powerSignal($server->pterodactyl_uuid, 'restart');
            } else {
                $this->powerSignal($server->pterodactyl_uuid, 'start');
            }

            return true;
        } catch (Throwable $e) {
            \Log::error('enterIdleMode failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Random ET-Map aus dem FastDL-Pool (PK3-Files).
     * Returns: map_slug (für DB-lookup) oder null.
     */
    protected function pickRandomIdleMap(string $mod = 'legacy', string $game = 'et'): ?string
    {
        $etGame = DB::table('fastdl_games')->where('slug', $game)->first();
        if (!$etGame) return null;

        $etDirs = DB::table('fastdl_directories')
            ->where('game_id', $etGame->id)
            ->pluck('id');

        $query = DB::table('fastdl_files as f')
            ->join('files as w', 'w.id', '=', 'f.wolffiles_file_id')
            ->whereIn('f.directory_id', $etDirs)
            ->where('f.filename', 'like', '%.pk3')
            ->where('f.is_active', 1)
            ->where('w.status', 'approved')
            ->where('w.idle_pool_blacklisted', 0);

        // Trickjump-Mods (etjump, etrun, tjmod) bekommen nur Maps mit "trickjump"-Tag
        $tjMods = ['etjump', 'etrun', 'tjmod'];
        $isTjMod = in_array($mod, $tjMods, true);

        if ($isTjMod) {
            $tjFileIds = DB::table('taggables as t')
                ->join('tags', 'tags.id', '=', 't.tag_id')
                ->where('tags.slug', 'trickjump')
                ->where('t.taggable_type', FileModel::class)
                ->pluck('t.taggable_id');

            if ($tjFileIds->isEmpty()) {
                \Log::warning('Idle-Mode: Keine Trickjump-Maps in DB', ['mod' => $mod]);
                return null;
            }

            $query->whereIn('w.id', $tjFileIds);
        }

        $slug = $query->inRandomOrder()->select('w.slug')->limit(1)->value('slug');

        if (!$slug && $isTjMod) {
            \Log::warning('Idle-Mode: TJ-Map-Pool leer nach Filter (kein FastDL-Match?)', ['mod' => $mod]);
        }

        return $slug;
    }

    /**
     * Aktueller Pterodactyl-Server-State (running/starting/stopping/offline)
     */
    protected function getServerState(string $uuid): string
    {
        try {
            $r = Http::withHeaders($this->headers())
                ->get("{$this->baseUrl}/api/client/servers/{$uuid}/resources");
            return $r->json('attributes.current_state') ?? 'unknown';
        } catch (Throwable $e) {
            return 'unknown';
        }
    }

    protected function extractBspNameFromPk3(string $s3FilePath): ?string
    {
        try {
            $url = \Storage::disk('s3')->temporaryUrl($s3FilePath, now()->addMinutes(5));
            $ext = strtolower(pathinfo($s3FilePath, PATHINFO_EXTENSION));
            $tmpPk3 = tempnam(sys_get_temp_dir(), 'mappk3_');

            if ($ext === 'pk3') {
                // Direkter PK3-Download - keine ZIP-Schicht
                $bytes = @file_get_contents($url);
                if (!$bytes) { @unlink($tmpPk3); return null; }
                file_put_contents($tmpPk3, $bytes);

            } elseif ($ext === 'zip') {
                // ZIP runter, erste PK3 darin extrahieren
                $tmpZip = tempnam(sys_get_temp_dir(), 'mapzip_');
                $bytes = @file_get_contents($url);
                if (!$bytes) { @unlink($tmpZip); @unlink($tmpPk3); return null; }
                file_put_contents($tmpZip, $bytes);

                $zip = new ZipArchive();
                if ($zip->open($tmpZip) !== true) {
                    @unlink($tmpZip); @unlink($tmpPk3); return null;
                }
                $pk3Found = false;
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = $zip->getNameIndex($i);
                    if (str_ends_with(strtolower($name), '.pk3')) {
                        file_put_contents($tmpPk3, $zip->getFromIndex($i));
                        $pk3Found = true;
                        break;
                    }
                }
                $zip->close();
                @unlink($tmpZip);
                if (!$pk3Found) { @unlink($tmpPk3); return null; }
            } else {
                @unlink($tmpPk3);
                return null;
            }

            // PK3 oeffnen, ersten maps/*.bsp finden
            $pk3 = new ZipArchive();
            if ($pk3->open($tmpPk3) !== true) { @unlink($tmpPk3); return null; }

            $bspName = null;
            for ($i = 0; $i < $pk3->numFiles; $i++) {
                $name = $pk3->getNameIndex($i);
                if (preg_match('#^maps/(.+)\\.bsp$#i', $name, $m)) {
                    $bspName = strtolower($m[1]);
                    break;
                }
            }
            $pk3->close();
            @unlink($tmpPk3);

            return $bspName;
        } catch (Throwable $e) {
            \Log::error("BSP-Extract failed: {$e->getMessage()}");
            return null;
        }
    }

    protected function pullFileToContainer(string $uuid, string $url, string $directory, string $filename): bool
    {
        try {
            $r = Http::withHeaders($this->headers() + ['Content-Type' => 'application/json'])
                ->post("{$this->baseUrl}/api/client/servers/{$uuid}/files/pull", [
                    'url' => $url,
                    'directory' => $directory,
                    'filename' => $filename,
                    'use_header' => false,
                ]);
            if (!$r->successful() && $r->status() !== 204) {
                \Log::error('Pull-API rejected', [
                    'status' => $r->status(),
                    'body' => substr($r->body(), 0, 500),
                    'uuid' => $uuid,
                    'filename' => $filename,
                ]);
                return false;
            }
            return true;
        } catch (Throwable $e) {
            \Log::error("Pull failed: {$e->getMessage()}");
            return false;
        }
    }

    protected function decompressInContainer(string $uuid, string $root, string $file): bool
    {
        try {
            $r = Http::withHeaders($this->headers() + ['Content-Type' => 'application/json'])
                ->post("{$this->baseUrl}/api/client/servers/{$uuid}/files/decompress", [
                    'root' => $root,
                    'file' => $file,
                ]);
            return $r->successful() || $r->status() === 204;
        } catch (Throwable $e) {
            \Log::error("Decompress failed: {$e->getMessage()}");
            return false;
        }
    }

    protected function deleteFilesFromContainer(string $uuid, string $root, array $files): bool
    {
        if (empty($files)) return true;
        try {
            $r = Http::withHeaders($this->headers() + ['Content-Type' => 'application/json'])
                ->post("{$this->baseUrl}/api/client/servers/{$uuid}/files/delete", [
                    'root' => $root,
                    'files' => array_values($files),
                ]);
            return $r->successful() || $r->status() === 204;
        } catch (Throwable $e) {
            \Log::error("Delete failed: {$e->getMessage()}");
            return false;
        }
    }

    protected function listContainerFiles(string $uuid, string $directory): array
    {
        try {
            $r = Http::withHeaders($this->headers())
                ->get("{$this->baseUrl}/api/client/servers/{$uuid}/files/list?directory=" . urlencode($directory));

            if (!$r->successful()) return [];
            $files = [];
            foreach ($r->json('data', []) as $f) {
                $a = $f['attributes'];
                $files[] = [
                    'name'    => $a['name'],
                    'size'    => $a['size'],
                    'is_file' => $a['is_file'],
                ];
            }
            return $files;
        } catch (Throwable $e) {
            return [];
        }
    }

    public function isConfigured(): bool
    {
        return !empty($this->baseUrl) && !empty($this->apiKey);
    }

    protected function headers(): array
    {
        return [
            'Authorization' => "Bearer {$this->apiKey}",
            'Content-Type'  => 'application/json',
            'Accept'        => 'Application/vnd.pterodactyl.v1+json',
        ];
    }
}
