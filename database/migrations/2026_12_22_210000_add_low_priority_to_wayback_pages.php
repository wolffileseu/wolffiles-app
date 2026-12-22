<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wayback_pages', function (Blueprint $table) {
            // Unwichtiges (Forum-Antworten, Wiki-Bearbeiten …) wird auch archiviert, aber zuletzt
            $table->boolean('low_priority')->default(false)->after('status');
            $table->index(['site_id', 'status', 'low_priority', 'attempts']);
        });
    }

    public function down(): void
    {
        Schema::table('wayback_pages', function (Blueprint $table) {
            $table->dropIndex(['site_id', 'status', 'low_priority', 'attempts']);
            $table->dropColumn('low_priority');
        });
    }
};
