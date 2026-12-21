<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Map-übergreifender Shader-Index: Shader-Name (klein, ohne Endung) → Bild, das der
        // Shader in einer anderen Map (oder einem Textur-Paket) zeigt.
        Schema::create('shared_shaders', function (Blueprint $table) {
            $table->string('stem', 255);
            $table->unsignedBigInteger('file_id');
            $table->string('image_stem', 255);
            $table->primary(['stem', 'file_id']);
            $table->index('file_id');
        });
        if (DB::getDriverName() === 'mysql' || DB::getDriverName() === 'mariadb') {
            DB::statement('ALTER TABLE shared_shaders MODIFY stem VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('shared_shaders');
    }
};
