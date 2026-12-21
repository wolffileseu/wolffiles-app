<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bild-Scan nach zeitgeschichtlichen Symbolen (NS-Kennzeichen).
 * Ein Bild (per Hash) kommt in vielen Dateien vor; die Entscheidung im Admin gilt für alle Vorkommen.
 * Vorschaubilder liegen in der DB (nur im Admin sichtbar, nie öffentlich auf S3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('symbol_scan_images', function (Blueprint $table) {
            $table->id();
            $table->string('hash', 64)->unique();
            $table->string('sample_path', 500);
            $table->float('score')->default(0)->index();
            $table->float('geo_score')->default(0);
            $table->float('clip_score')->default(0);
            $table->string('label', 100)->nullable();
            $table->string('source', 20)->default('image'); // image | name
            $table->string('status', 10)->default('pending')->index(); // pending | flagged | safe
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
        DB::statement('ALTER TABLE symbol_scan_images ADD thumb MEDIUMBLOB NULL');

        Schema::create('symbol_scan_occurrences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('image_id')->constrained('symbol_scan_images')->cascadeOnDelete();
            $table->foreignId('file_id')->constrained('files')->cascadeOnDelete();
            $table->string('path', 500);
            $table->unique(['image_id', 'file_id'], 'symbol_occ_unique');
            $table->index('file_id');
        });

        Schema::table('files', function (Blueprint $table) {
            $table->boolean('has_historical_symbols')->default(false)->index();
        });
    }

    public function down(): void
    {
        Schema::table('files', fn (Blueprint $t) => $t->dropColumn('has_historical_symbols'));
        Schema::dropIfExists('symbol_scan_occurrences');
        Schema::dropIfExists('symbol_scan_images');
    }
};
