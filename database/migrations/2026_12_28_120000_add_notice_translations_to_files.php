<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('files', function (Blueprint $table) {
            // Hinweis der Redaktion je Sprache (z. B. "Map fehlerhaft veröffentlicht"); Datei, Beschreibung und Readme bleiben unverändert
            $table->json('notice_translations')->nullable()->after('description_translations');
        });
    }

    public function down(): void
    {
        Schema::table('files', function (Blueprint $table) {
            $table->dropColumn('notice_translations');
        });
    }
};
