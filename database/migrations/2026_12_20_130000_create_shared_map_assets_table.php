<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Map-übergreifender Textur-Index: Textur-Pfad (klein, ohne Endung) → S3-Key in irgendeiner Map.
        Schema::create('shared_map_assets', function (Blueprint $table) {
            $table->string('stem', 255)->primary();
            $table->string('s3_key', 512);
            $table->unsignedBigInteger('file_id')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shared_map_assets');
    }
};
