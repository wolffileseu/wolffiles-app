<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Dateiname ohne Ordner (klein, ohne Endung) – für den Ersatz über gleichen Dateinamen
        Schema::table('shared_map_assets', function (Blueprint $table) {
            $table->string('name', 191)->nullable()->after('stem');
        });
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE shared_map_assets MODIFY name VARCHAR(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL');
            DB::statement("UPDATE shared_map_assets SET name = LEFT(SUBSTRING_INDEX(stem, '/', -1), 191)");
        }
        Schema::table('shared_map_assets', function (Blueprint $table) {
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::table('shared_map_assets', function (Blueprint $table) {
            $table->dropIndex(['name']);
            $table->dropColumn('name');
        });
    }
};
