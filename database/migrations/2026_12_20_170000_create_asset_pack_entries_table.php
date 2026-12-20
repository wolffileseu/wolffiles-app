<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Verzeichnis: welche Textur (Stem, klein, ohne Endung) steckt in welchem Paket (Datei ohne Map).
        // Hochgeladen werden nur Texturen, die eine Map tatsächlich vermisst.
        DB::statement('CREATE TABLE asset_pack_entries (
            stem VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
            file_id BIGINT UNSIGNED NOT NULL,
            PRIMARY KEY (stem, file_id),
            KEY asset_pack_entries_file_id_index (file_id)
        )');
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_pack_entries');
    }
};
