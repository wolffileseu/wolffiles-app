<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wayback_pages', function (Blueprint $table) {
            // Seite hat zuletzt nur weitergeleitet (z. B. "/" → "/public/")
            $table->text('redirect_to')->nullable()->after('digest');
            // Letzter normaler Stand – falls die Weiterleitung ins Leere oder auf sich selbst zeigt
            $table->string('fallback_timestamp', 14)->nullable()->after('redirect_to');
            $table->string('fallback_digest', 64)->nullable()->after('fallback_timestamp');
        });
    }

    public function down(): void
    {
        Schema::table('wayback_pages', function (Blueprint $table) {
            $table->dropColumn(['redirect_to', 'fallback_timestamp', 'fallback_digest']);
        });
    }
};
