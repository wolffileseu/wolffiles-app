<?php

use App\Support\WaypointFiles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Wegpunkte aus Uploads, die ein Admin freigeben muss (siehe OmnibotWaypointService)
        Schema::create('omnibot_submissions', function (Blueprint $table) {
            $table->id();
            $table->string('game', 8);
            $table->string('map', 100);
            $table->char('hash', 40);
            $table->string('kind', 10);
            $table->string('status', 10)->default('pending');
            $table->foreignId('file_id')->nullable()->constrained()->nullOnDelete();
            $table->json('files');
            $table->json('report');
            $table->string('error', 600)->nullable();
            $table->string('commit', 40)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            // Dasselbe wird nie zweimal vorgelegt, auch nicht nach einer Ablehnung
            $table->unique(['game', 'map', 'hash']);
            $table->index(['status', 'id']);
        });

        // Welche Uploads Wegpunkte zu welcher Map enthalten: erspart /api/v1/bots das Durchsuchen aller Dateilisten
        Schema::create('file_waypoints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_id')->constrained()->cascadeOnDelete();
            $table->string('map', 100);
            $table->json('entries');
            $table->unique(['file_id', 'map']);
            $table->index('map');
        });
        WaypointFiles::rebuild();
    }

    public function down(): void
    {
        Schema::dropIfExists('file_waypoints');
        Schema::dropIfExists('omnibot_submissions');
    }
};
