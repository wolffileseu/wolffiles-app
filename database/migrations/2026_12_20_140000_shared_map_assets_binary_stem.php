<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Stems werden in PHP schon kleingeschrieben; die Standard-Collation würde zusätzlich
        // Akzente und Leerzeichen am Ende ignorieren → falsche "Duplicate entry"-Fehler.
        DB::statement('ALTER TABLE shared_map_assets MODIFY stem VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE shared_map_assets MODIFY stem VARCHAR(255) NOT NULL');
    }
};
