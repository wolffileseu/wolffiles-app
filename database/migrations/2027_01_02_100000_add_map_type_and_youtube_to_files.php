<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('files', function (Blueprint $table) {
            // Spielart der Map, siehe File::MAP_TYPES
            $table->string('map_type', 20)->nullable()->index()->after('objectives');
            // Video auf YouTube (nur die 11-stellige Kennung)
            $table->string('youtube_id', 11)->nullable()->index()->after('map_type');
        });
    }

    public function down(): void
    {
        Schema::table('files', function (Blueprint $table) {
            $table->dropColumn(['map_type', 'youtube_id']);
        });
    }
};
