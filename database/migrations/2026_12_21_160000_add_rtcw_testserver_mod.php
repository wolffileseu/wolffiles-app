<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * RtCW-Testserver: Basis-Mod "main" für das RtCW-Egg. ET-Mods ohne Egg-Liste
 * (bisher "passt zu allen") werden auf die ET-Eggs begrenzt, damit sie nicht
 * auf RtCW-Servern angeboten werden.
 */
return new class extends Migration {
    public function up(): void
    {
        $rtcw = (int) config('services.pterodactyl.eggs.rtcw');
        $etEggs = array_values(array_unique(array_map('intval', [
            config('services.pterodactyl.eggs.etl'),
            config('services.pterodactyl.eggs.et'),
        ])));

        DB::table('testserver_mods')->whereNull('compatible_egg_ids')
            ->update(['compatible_egg_ids' => json_encode($etEggs)]);

        if (! DB::table('testserver_mods')->where('slug', 'rtcw-main')->exists()) {
            DB::table('testserver_mods')->insert([
                'slug'                => 'rtcw-main',
                'display_name'        => 'RtCW (Vanilla)',
                'short_description'   => 'Return to Castle Wolfenstein Multiplayer ohne Mod (iortcw)',
                'default_config_file' => 'server.cfg',
                'fs_game_dir'         => 'main',
                'enabled'             => true,
                'show_on_public'      => true,
                'sort_order'          => 100,
                'compatible_egg_ids'  => json_encode([$rtcw]),
                'created_at'          => now(),
                'updated_at'          => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('testserver_mods')->where('slug', 'rtcw-main')->delete();
    }
};
