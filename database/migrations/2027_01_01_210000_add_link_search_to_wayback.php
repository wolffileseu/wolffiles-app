<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wayback_pages', function (Blueprint $table) {
            // Wann diese Seite nach Links auf andere Websites durchsucht wurde
            $table->timestamp('links_at')->nullable();
        });
        Schema::table('wayback_candidates', function (Blueprint $table) {
            $table->json('link_sites')->nullable();          // IDs der archivierten Websites, die darauf verweisen
            $table->boolean('wanted')->default(false);       // ausdrücklich gewünscht: zuerst, ohne Themenprüfung
        });
    }

    public function down(): void
    {
        Schema::table('wayback_pages', fn (Blueprint $table) => $table->dropColumn('links_at'));
        Schema::table('wayback_candidates', fn (Blueprint $table) => $table->dropColumn(['link_sites', 'wanted']));
    }
};
