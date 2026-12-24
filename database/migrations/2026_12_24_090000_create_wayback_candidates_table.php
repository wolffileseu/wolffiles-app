<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Websites, die in Readmes/Beschreibungen unserer Dateien genannt werden (Clans, Mapper, Mods) –
 * Vorschläge für das Wayback-Archiv.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wayback_candidates', function (Blueprint $table) {
            $table->id();
            $table->string('domain', 191)->unique();
            $table->string('sample_url', 500)->nullable();
            $table->unsignedInteger('mentions')->default(0);
            $table->json('file_ids')->nullable();
            // new → geprüft (bei archive.org vorhanden) / missing (nichts gespeichert) / added / ignored
            $table->string('status', 16)->default('new')->index();
            $table->string('first_capture', 14)->nullable();
            $table->string('last_capture', 14)->nullable();
            $table->unsignedSmallInteger('years')->nullable();
            $table->foreignId('site_id')->nullable()->constrained('wayback_sites')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wayback_candidates');
    }
};
