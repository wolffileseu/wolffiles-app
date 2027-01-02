<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('files', function (Blueprint $table) {
            // Erscheinungsdatum der Map/Mod selbst (nicht des Uploads), so genau wie bekannt: JJJJ, JJJJ-MM oder JJJJ-MM-TT
            $table->string('released', 10)->nullable()->after('version');
            // true = nur aus dem Zeitstempel einer Datei im Paket geschätzt
            $table->boolean('released_approx')->default(false)->after('released');
            // Spielziele je Sprache: {"en": {"axis": [...], "allies": [...], "goals": [...]}, "de": {...}}
            $table->json('objectives')->nullable()->after('released_approx');
        });
    }

    public function down(): void
    {
        Schema::table('files', function (Blueprint $table) {
            $table->dropColumn(['released', 'released_approx', 'objectives']);
        });
    }
};
