<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Meiste gleichzeitige Spieler je Server und Map, siehe App\Services\Tracker\MapPeaks; füllt tracker:map-peaks
        Schema::create('tracker_map_peaks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained('tracker_servers')->cascadeOnDelete();
            $table->string('map_name', 100);
            $table->unsignedInteger('peak')->default(0);
            $table->unique(['server_id', 'map_name']);
            $table->index(['map_name', 'peak']);
        });
        // Stand eines früheren Anlegens: sonst gälte die leere Tabelle als fertig gerechnet
        Setting::where('key', 'tracker_map_peaks_last_id')->get()->each->delete();
    }

    public function down(): void
    {
        Schema::dropIfExists('tracker_map_peaks');
    }
};
