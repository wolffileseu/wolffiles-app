<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

/** Symbol-Prüfung: Abdruck des Bildes und Stapel fast gleicher Bilder (group_id = Nummer des ersten Bilds im Stapel). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('symbol_scan_images', function (Blueprint $table) {
            $table->char('fingerprint', 64)->nullable();
            $table->unsignedBigInteger('group_id')->nullable()->index();
        });

        // Ohne Stapel zeigt die Seite jedes Bild einzeln: ein Fehler hier darf das Update nicht aufhalten
        try {
            Artisan::call('symbols:group');
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function down(): void
    {
        Schema::table('symbol_scan_images', function (Blueprint $table) {
            $table->dropIndex(['group_id']);
            $table->dropColumn(['fingerprint', 'group_id']);
        });
    }
};
