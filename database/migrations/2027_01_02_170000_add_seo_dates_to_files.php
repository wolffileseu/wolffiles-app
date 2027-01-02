<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('files', function (Blueprint $table) {
            // Letzte Änderung am Inhalt der Dateiseite, für Sitemap und Suchmaschinen. updated_at taugt dafür nicht:
            // bis hierhin hat es jeder Aufruf der Seite verstellt. Leer = seit der Veröffentlichung unbekannt.
            $table->timestamp('content_updated_at')->nullable();
            // Wann das YouTube-Video erschienen ist (trägt youtube:sync ein); leer = unbekannt
            $table->timestamp('youtube_published_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('files', function (Blueprint $table) {
            $table->dropColumn(['content_updated_at', 'youtube_published_at']);
        });
    }
};
