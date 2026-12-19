<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Merkt sich, ab wann TGA-Bilder korrekt (ohne doppeltes -flip) konvertiert
 * werden. screenshots:fix-tga-orientation repariert nur ältere Screenshots.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => 'tga_orientation_fix_cutoff'],
            ['group' => 'system', 'value' => now()->toDateTimeString(), 'type' => 'string',
             'description' => 'Ab hier werden TGA-Screenshots richtig herum gespeichert', 'created_at' => now(), 'updated_at' => now()]
        );
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'tga_orientation_fix_cutoff')->delete();
    }
};
